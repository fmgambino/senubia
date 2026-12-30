<?php
// Mercado Pago Suscripciones: contrato pendiente, consentimiento en checkout MP,
// facturas verificadas en la API, nunca activar por retorno del navegador.
function mp_subscription_schema(): void {
    static $ready=false;
    if ($ready) return;
    $marker=ROOT.'/storage/schema-027-billing.lock';
    if (!is_file($marker)) {
        $lock=fopen(ROOT.'/storage/schema-027-billing.mutex','c');
        if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Migración de suscripciones bloqueada.');
        try {
            if (!is_file($marker)) {
                foreach (explode(';',file_get_contents(ROOT.'/database/migrations/027-billing.sql')) as $q)
                    if (trim($q)!=='') sql($q);
                if (file_put_contents($marker,'027-billing',LOCK_EX)===false) throw new RuntimeException('Migración no registrada.');
            }
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    // Reparación idempotente de instalaciones que recibieron un esquema previo al candidato final.
    $repair=ROOT.'/storage/schema-027-billing2.lock';
    if(!is_file($repair)){
        $lock=fopen(ROOT.'/storage/schema-027-billing.mutex','c');
        if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Revisión de esquema de suscripciones bloqueada.');
        try{
            if(!is_file($repair)){
                if(!sql("SHOW COLUMNS FROM snb_mp_contracts LIKE 'payer_email'")->fetch())sql("ALTER TABLE snb_mp_contracts ADD COLUMN payer_email TEXT NULL");
                if(!sql("SHOW COLUMNS FROM snb_mp_contracts LIKE 'start_on'")->fetch())sql("ALTER TABLE snb_mp_contracts ADD COLUMN start_on DATE NULL");
                if(!sql("SHOW COLUMNS FROM snb_mp_charges LIKE 'entitlement_applied'")->fetch())sql("ALTER TABLE snb_mp_charges ADD COLUMN entitlement_applied TINYINT NOT NULL DEFAULT 0");
                if(file_put_contents($repair,'027-billing2',LOCK_EX)===false)throw new RuntimeException('Revisión de esquema no registrada.');
            }
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    $ready=true;
}
function mp_cycle_names(): array { return [1=>'Mensual',3=>'Trimestral',6=>'Semestral',12=>'Anual']; }
function mp_iso_date(?string $s): ?string {
    if (!$s) return null;
    try {return (new DateTimeImmutable($s))->setTimezone(new DateTimeZone('America/Argentina/Tucuman'))->format('Y-m-d H:i:s');}
    catch(Throwable) {return null;}
}
function mp_decimal_cents(mixed $v): ?int {
    if (is_float($v)) {
        if (!is_finite($v) || abs($v-round($v,2))>0.000001) return null;
        $v=number_format($v,2,'.','');
    }
    return mp_amount_cents($v);
}
function mp_fmt_cents(int $v): string { return sprintf('%d.%02d',intdiv($v,100),$v%100); }
function mp_discounted_amount(array $cycle): string {
    $base=mp_decimal_cents($cycle['price']??null);
    $disc=mp_decimal_cents($cycle['discount']??0);
    if ($base===null || $disc===null || $disc>10000 || $base<=0) throw new RuntimeException('Precio o descuento no válido.');
    return mp_fmt_cents((int)round($base*(10000-$disc)/10000,0,PHP_ROUND_HALF_UP));
}
function mp_provider_id_valid(string $id): bool {return preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$id)===1;}
function mp_recurring_payload(array $c,string $email,string $back): array {
    if (!isset(mp_cycle_names()[(int)$c['months']]) || !filter_var($email,FILTER_VALIDATE_EMAIL) || !mp_provider_id_valid($c['external_reference']) || $c['currency']!=='ARS' || !str_starts_with($back,'https://') || (mp_decimal_cents($c['amount'])??0)<=0) throw new RuntimeException('Datos de suscripción inválidos (Mercado Pago Argentina requiere ARS).');
    $rec=['frequency'=>(int)$c['months'],'frequency_type'=>'months','transaction_amount'=>(float)$c['amount'],'currency_id'=>$c['currency']];
    if(!empty($c['start_on']))$rec['start_date']=(new DateTimeImmutable($c['start_on'].' 00:00:00',new DateTimeZone('America/Argentina/Tucuman')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
    return ['reason'=>'SENUBIA '.mp_cycle_names()[(int)$c['months']],
        'external_reference'=>$c['external_reference'],'payer_email'=>$email,
        'auto_recurring'=>$rec,
        'back_url'=>$back,'status'=>'pending'];
}
function mp_contract_matches(array $c,array $r): bool {
    $rec=$r['auto_recurring']??[];
    return mp_provider_id_valid((string)($r['id']??'')) &&
        (empty($c['remote_id']) || $c['remote_id']===$r['id']) &&
        ($r['external_reference']??'')===$c['external_reference'] &&
        (empty($c['start_on'])||substr(mp_iso_date($rec['start_date']??null)??'',0,10)===$c['start_on']) &&
        (int)($rec['frequency']??0)===(int)$c['months'] && ($rec['frequency_type']??'')==='months' &&
        ($rec['currency_id']??'')===$c['currency'] &&
        mp_decimal_cents($rec['transaction_amount']??null)===mp_decimal_cents($c['amount']) &&
        in_array($r['status']??'', ['pending','authorized','paused','cancelled'],true);
}
function mp_invoice_matches(array $c,array $inv): bool {
    return mp_provider_id_valid((string)($inv['id']??'')) &&
        ($inv['preapproval_id']??'')===$c['remote_id'] &&
        ((string)($inv['external_reference']??'')==='' || $inv['external_reference']===$c['external_reference']) &&
        ($inv['currency_id']??'')===$c['currency'] &&
        mp_decimal_cents($inv['transaction_amount']??null)===mp_decimal_cents($c['amount']);
}
function mp_payment_matches(array $c,array $inv,array $p): bool {
    return mp_invoice_matches($c,$inv) &&
        !empty($inv['payment']['id']) &&
        (string)$inv['payment']['id']===(string)($p['id']??'') &&
        ($p['currency_id']??'')===$c['currency'] &&
        mp_decimal_cents($p['transaction_amount']??null)===mp_decimal_cents($c['amount']) &&
        ((string)($p['external_reference']??'')==='' || $p['external_reference']===$c['external_reference']) &&
        (($p['live_mode']??null)===($c['environment']==='production'));
}
function mp_coverage_end(string $start,int $months): string {
    if (!isset(mp_cycle_names()[$months])) throw new RuntimeException('Ciclo inválido.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$start);
    if (!$d || $d->format('Y-m-d')!==$start) throw new RuntimeException('Fecha inválida.');
    // Mantener el día de renovación o el último día del mes de destino.
    $dest=$d->modify('first day of this month')->modify("+$months months");
    $next=$dest->setDate((int)$dest->format('Y'),(int)$dest->format('m'),min((int)$d->format('d'),(int)$dest->format('t')));
    return $next->modify('-1 day')->format('Y-m-d');
}
function mp_secret_row(string $env, bool $requireEnabled=false): array {
    if (!in_array($env,['test','production'],true)) throw new RuntimeException('Entorno inválido.');
    $s=sql('SELECT * FROM snb_mp_credentials WHERE owner_id=0 AND environment=?',[$env])->fetch();
    if (!$s || empty($s['access_token']) || ($requireEnabled && (empty($s['enabled'])||empty($s['validated_at'])))) throw new RuntimeException('Configurá y validá las credenciales de Suscripciones.');
    return $s;
}
function mp_recurring_api(string $env,string $method,string $path,?array $body=null,string $idempotency=''): array {
    $s=mp_secret_row($env);
    return api_mp($method,$path,unseal($s['access_token']),$body,$idempotency);
}
function mp_sub_signature_valid(string $id,string $sig,string $requestId,string $secret,int $now): bool {
    if(!mp_provider_id_valid($id)||!$secret||!preg_match('/^[a-zA-Z0-9_.-]{1,200}$/D',$requestId))return false;
    $parts=[];
    foreach(explode(',',$sig) as $part){$kv=explode('=',trim($part),2);if(count($kv)===2){if(isset($parts[$kv[0]]))return false;$parts[$kv[0]]=$kv[1];}}
    $ts=$parts['ts']??'';$v1=$parts['v1']??'';
    if(!ctype_digit($ts)||strlen($ts)>16||!preg_match('/^[a-fA-F0-9]{64}$/D',$v1))return false;
    $timestamp=(int)$ts;if($timestamp>100000000000)$timestamp=intdiv($timestamp,1000);
    if(abs($now-$timestamp)>600)return false;
    return hash_equals(hash_hmac('sha256','id:'.strtolower($id).';request-id:'.$requestId.';ts:'.$ts.';',$secret),strtolower($v1));
}
function mp_with_lock(string $name,callable $f): mixed {
    $lock='senubia-mp-'.substr(hash('sha256',$name),0,48);
    if (!(int)sql('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()) throw new RuntimeException('Otra operación está procesándose. Volvé a intentar.');
    try { return $f(); } finally {sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function mp_api_message(Throwable $e): string {
    return match((int)$e->getCode()){
        401=>'Mercado Pago rechazó las credenciales (401). Verificá Access Token del entorno seleccionado y validación del vendedor.',
        403=>'Mercado Pago rechazó Suscripciones (403). Revisá la verificación de datos del vendedor, habilitación de Suscripciones y credencial de la aplicación; no corresponde Orders.',
        429=>'Mercado Pago limitó temporalmente las consultas. Volvé a intentar más tarde.',
        default=>'Mercado Pago no confirmó la operación. Consultá su estado; no se duplicará automáticamente.'
    };
}
function mp_recurring_settings_route(string $method): never {
    super();
    $env=(string)($_GET['environment']??'production');
    if (!in_array($env,['production','test'],true)) fail('Entorno inválido.',422);
    $old=sql('SELECT * FROM snb_mp_credentials WHERE owner_id=0 AND environment=?',[$env])->fetch()?:[];
    $fields=['public_key','access_token','application_id','client_id','client_secret','webhook_secret'];
    if ($method==='GET') {
        $result=['environment'=>$env,'api'=>'subscriptions','enabled'=>(bool)($old['enabled']??false),
            'validated_at'=>$old['validated_at']??null,
            'webhook'=>rtrim(config()['base_url'],'/').'/api.php?action=webhook&owner=0&mp_env='.$env];
        foreach($fields as $field)$result['has_'.$field]=!empty($old[$field]);
        reply($result);
    }
    if ($method!=='POST') fail('Método no permitido.',405);
    $b=input(); $vals=[]; $enabled=!empty($b['enabled']);
    foreach($fields as $field){
        $v=$b[$field]??'';
        if(!is_string($v)||strlen($v)>1000||preg_match('/[\x00-\x20\x7f]/',$v)) fail('Credencial inválida: '.$field,422);
        $vals[$field]=$v!==''?seal($v):($old[$field]??'');
    }
    $token=unseal($vals['access_token']);
    $secret=unseal($vals['webhook_secret']);
    $pub=unseal($vals['public_key']);
    if($pub!==''&&!preg_match('/^(?:APP_USR|TEST)-[A-Za-z0-9_-]+$/D',$pub))fail('Formato de Public Key inválido.',422);
    if($token!==''&&!preg_match('/^(?:APP_USR|TEST)-[A-Za-z0-9_-]+$/D',$token))fail('Formato de Access Token inválido.',422);
    if($pub!==''&&hash_equals($pub,$token))fail('La Public Key y el Access Token no son la misma credencial.',422);
    if($env==='production'&&str_starts_with($token,'TEST-'))fail('Usá la credencial del entorno Producción.',422);
    $other=sql('SELECT access_token FROM snb_mp_credentials WHERE owner_id=0 AND environment<>?',[$env])->fetchColumn();
    if($token!==''&&!empty($other)&&hash_equals(unseal($other),$token))fail('No reutilices el mismo Access Token entre prueba y producción.',422);
    if($enabled){
        if($token===''||$secret==='')fail('Configurá Access Token y secreto de Webhooks.',422);
        try {
            foreach(['/preapproval_plan/search?limit=1&offset=0','/preapproval/search?limit=1&offset=0'] as $path){
                $r=api_mp('GET',$path,$token);
                if(!isset($r['results'])||!is_array($r['results']))throw new RuntimeException('Respuesta de Suscripciones no reconocida.');
            }
            if($env==='test'){
                $identity=api_mp('GET','/users/me',$token);
                if(!str_starts_with($token,'TEST-')&&!in_array('test_user',$identity['tags']??[],true)&&($identity['test_user']??false)!==true)
                    fail('No se pudo confirmar que la credencial pertenezca a una cuenta vendedora de prueba. El checkout de ensayo no se habilita.',422);
            }
            // No perder la posibilidad de verificar contratos ya creados si se rota la credencial.
            $existing=sql("SELECT * FROM snb_mp_contracts WHERE environment=? AND remote_id IS NOT NULL AND status<>'cancelled'",[$env])->fetchAll();
            foreach($existing as $c){
                $r=api_mp('GET','/preapproval/'.rawurlencode($c['remote_id']),$token);
                if(!mp_contract_matches($c,$r))throw new RuntimeException('La credencial no corresponde a los contratos vigentes.');
            }
        }catch(Throwable $e){fail(mp_api_message($e),($e->getCode()===429?503:422));}
    } elseif(!empty($old['access_token']) && !hash_equals(unseal($old['access_token']),$token) && sql("SELECT 1 FROM snb_mp_contracts WHERE environment=? AND status<>'cancelled' LIMIT 1",[$env])->fetchColumn()){
        fail('Validá la nueva credencial antes de modificarla; existen contratos vigentes.',409);
    }
    sql('INSERT INTO snb_mp_credentials(owner_id,environment,public_key,access_token,application_id,client_id,client_secret,webhook_secret,enabled,validated_at) VALUES(0,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE public_key=VALUES(public_key),access_token=VALUES(access_token),application_id=VALUES(application_id),client_id=VALUES(client_id),client_secret=VALUES(client_secret),webhook_secret=VALUES(webhook_secret),enabled=VALUES(enabled),validated_at=VALUES(validated_at)',
        [$env,...array_values($vals),$enabled?1:0,$enabled?date('Y-m-d H:i:s'):null]);
    audit('subscription.credentials',['environment'=>$env,'enabled'=>$enabled],0);
    reply(['ok'=>true,'environment'=>$env,'validated'=>$enabled]);
}
function mp_cycle_get(int $plan,int $months): array {
    $c=sql('SELECT c.*,p.name,p.max_students,p.enabled AS plan_enabled FROM snb_billing_cycles c JOIN plans p ON p.id=c.plan_id WHERE c.plan_id=? AND c.months=?',[$plan,$months])->fetch();
    if(!$c)throw new RuntimeException('Ciclo sin precio configurado.');
    return $c;
}
function mp_plan_link_sync(int $plan,int $months,string $env): array {
    $s=mp_secret_row($env,true);
    return mp_with_lock("plan:$plan:$months:$env",function()use($plan,$months,$env){
        $c=mp_cycle_get($plan,$months); $amount=mp_discounted_amount($c);
        if(!$c['enabled']||!$c['plan_enabled']||$c['currency']!=='ARS'||(float)$amount<=0)throw new RuntimeException('Publicá el plan y su ciclo ARS antes de sincronizarlo.');
        $link=sql('SELECT * FROM snb_mp_plan_links WHERE plan_id=? AND months=? AND environment=?',[$plan,$months,$env])->fetch();
        if(!$link){
            $ref='SNBPLAN-'.bin2hex(random_bytes(16));
            sql("INSERT INTO snb_mp_plan_links(plan_id,months,environment,external_reference,status) VALUES(?,?,?,?,'new')",[$plan,$months,$env,$ref]);
            $link=['external_reference'=>$ref,'status'=>'new','remote_id'=>null];
        }
        $payload=['reason'=>substr('SENUBIA '.$c['name'].' '.mp_cycle_names()[$months],0,250),'external_reference'=>$link['external_reference'],
          'auto_recurring'=>['frequency'=>$months,'frequency_type'=>'months','transaction_amount'=>(float)$amount,'currency_id'=>'ARS'],
          'back_url'=>rtrim(config()['base_url'],'/').'/index.php'];
        $id=$link['remote_id'];
        // Una respuesta perdida nunca debe crear un segundo plan; buscar la referencia exacta.
        if(!$id&&$link['status']==='creating'){
            $found=mp_recurring_api($env,'GET','/preapproval_plan/search?'.http_build_query(['q'=>$link['external_reference'],'limit'=>100]));
            $matches=array_values(array_filter($found['results']??[],fn($r)=>($r['external_reference']??'')===$link['external_reference']));
            if(count($matches)!==1)throw new RuntimeException('Creación anterior no confirmada. Revisá el plan en Mercado Pago, no se duplicará.');
            $id=(string)$matches[0]['id'];
            if(!mp_provider_id_valid($id))throw new RuntimeException('ID de plan inválido.');
            sql('UPDATE snb_mp_plan_links SET remote_id=? WHERE plan_id=? AND months=? AND environment=?',[$id,$plan,$months,$env]);
        }
        if($id){
            if(!mp_provider_id_valid($id))throw new RuntimeException('ID de plan inválido.');
            $r=mp_recurring_api($env,'PUT','/preapproval_plan/'.rawurlencode($id),$payload);
        } else {
            sql("UPDATE snb_mp_plan_links SET status='creating' WHERE plan_id=? AND months=? AND environment=?",[$plan,$months,$env]);
            try{$r=mp_recurring_api($env,'POST','/preapproval_plan',$payload,$link['external_reference']);}
            catch(Throwable $e){if(in_array((int)$e->getCode(),[400,401,403,422],true))sql("UPDATE snb_mp_plan_links SET status='new' WHERE plan_id=? AND months=? AND environment=? AND remote_id IS NULL",[$plan,$months,$env]);throw $e;}
            $id=(string)($r['id']??'');
        }
        $a=$r['auto_recurring']??[];
        if(!mp_provider_id_valid($id)||($r['id']??'')!==$id||($r['external_reference']??'')!==$link['external_reference']||
          ($a['frequency_type']??'')!=='months'||(int)($a['frequency']??0)!==$months||($a['currency_id']??'')!=='ARS'||
          mp_decimal_cents($a['transaction_amount']??null)!==mp_decimal_cents($amount))throw new RuntimeException('El plan remoto no coincide con lo configurado.');
        sql("UPDATE snb_mp_plan_links SET remote_id=?,status='synced',synced_at=NOW() WHERE plan_id=? AND months=? AND environment=?",[$id,$plan,$months,$env]);
        audit('subscription.plan_synced',['plan_id'=>$plan,'months'=>$months,'environment'=>$env],0);
        return ['ok'=>true,'status'=>'synced','id'=>$id];
    });
}
function mp_contract_checkout(array $p,string $env,bool $consent,string $testEmail=''): array {
    if(!$consent)throw new RuntimeException('Confirmá la autorización de débito recurrente en Mercado Pago.');
    if((int)$p['owner_id']!==0||$p['purpose']!=='subscription'||(int)$p['payer_user_id']!==(int)user()['id'])fail('Solo el titular puede iniciar la suscripción.',403);
    if($env==='test'){
        super();
        if(!filter_var($testEmail,FILTER_VALIDATE_EMAIL)||!str_ends_with(strtolower($testEmail),'@testuser.com'))fail('Para prueba usá exclusivamente el e-mail del comprador de prueba @testuser.com de Mercado Pago.',422);
    }
    mp_secret_row($env,true);
    $t=(int)$p['tenant_id']; $id=(int)$p['id'];
    if(!empty(setting('demo:'.$t)['created']))fail('La institución DEMO no admite cobros.',403);
    return mp_with_lock("tenant:$t",function()use($p,$t,$id,$env,$testEmail){
        $p=sql('SELECT * FROM payments WHERE id=? AND tenant_id=?',[$id,$t])->fetch();
        if(!$p||!in_array($p['status'],['pending','rejected'],true)||!empty($p['mp_order_id'])||$p['method']==='transfer'||(!empty($p['checkout_url'])&&$p['method']!=='mercadopago'&&$p['method']!=='mp_test'))fail('La operación tiene otro medio de pago o ya está en revisión.',409);
        $c=sql('SELECT * FROM snb_mp_contracts WHERE payment_id=?',[$id])->fetch();
        if($c&&$env!==$c['environment'])fail('El entorno de esta operación no puede cambiarse.',409);
        if($c&&$c['status']==='cancelled')fail('Esta suscripción fue cancelada. Creá una nueva operación.',409);
        if(!$c){
            if(!empty($p['checkout_url']))fail('La operación tiene un checkout anterior. Consultá su estado; no se iniciará un débito duplicado.',409);
            if($env==='production'&&sql("SELECT 1 FROM payments WHERE tenant_id=? AND purpose='subscription' AND status='review' LIMIT 1",[$t])->fetchColumn())fail('Existe una transferencia de suscripción en revisión. Esperá su resolución.',409);
            if($env==='production'&&sql('SELECT 1 FROM snb_mp_contracts WHERE active_tenant=?',[$t])->fetchColumn())fail('Ya existe una suscripción de débito para esta institución; consultá o cancelá la anterior.',409);
            $snap=json_decode($p['plan_snapshot']??'',true);
            $months=(int)($snap['months']??0);
            if(!isset(mp_cycle_names()[$months])||$p['currency']!=='ARS')fail('Mercado Pago Argentina admite ciclos configurados en ARS.',422);
            if(($snap['max_students']??null)!==null&&student_count($t)>(int)$snap['max_students'])fail('El plan no cubre los alumnos activos.',409);
            $email=$env==='test'?$testEmail:(string)sql('SELECT email FROM users WHERE id=?',[$p['payer_user_id']])->fetchColumn();
            if(!filter_var($email,FILTER_VALIDATE_EMAIL))fail('Correo del titular inválido.',422);
            $paidThrough=$env==='production'?sql("SELECT ends_on FROM subscriptions WHERE tenant_id=? AND status='active' AND ends_on>=CURDATE()",[$t])->fetchColumn():null;
            $start=$paidThrough?(new DateTimeImmutable($paidThrough))->modify('+1 day')->format('Y-m-d'):null;
            if($start&&$start>(new DateTimeImmutable('today'))->modify('+2 years')->format('Y-m-d'))fail('El período ya pagado excede la ventana para programar el próximo débito.',422);
            sql('INSERT INTO snb_mp_contracts(tenant_id,active_tenant,payment_id,plan_id,payer_user_id,months,amount,currency,environment,external_reference,payer_email,start_on) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$t,$env==='production'?$t:null,$id,$p['plan_id'],$p['payer_user_id'],$months,$p['amount'],$p['currency'],$env,$p['reference'],seal($email),$start]);
            $c=sql('SELECT * FROM snb_mp_contracts WHERE payment_id=?',[$id])->fetch();
        }
        if(empty($c['payer_email'])){
            $email=$env==='test'?$testEmail:(string)sql('SELECT email FROM users WHERE id=?',[$p['payer_user_id']])->fetchColumn();
            if(!filter_var($email,FILTER_VALIDATE_EMAIL))fail('Correo del titular inválido.',422);
            $c['payer_email']=seal($email);sql('UPDATE snb_mp_contracts SET payer_email=? WHERE id=?',[$c['payer_email'],$c['id']]);
        }
        if($env==='test'&&!hash_equals(unseal($c['payer_email']),$testEmail))fail('El comprador de prueba no puede cambiarse en este contrato.',409);
        if(!empty($c['remote_id'])&&mp_checkout_url_valid((string)$c['checkout_url'])){
            return ['url'=>$c['checkout_url'],'preapproval_id'=>$c['remote_id'],'status'=>$c['status']];
        }
        $email=unseal($c['payer_email']);
        $back=public_base().'index.php?payment='.$id;
        $payload=mp_recurring_payload($c,$email,$back);
        // Una suscripción pendiente no contiene tarjeta ni autorización del vendedor.
        if($c['creation_attempted_at']){
            $query=http_build_query(['payer_email'=>$email,'limit'=>100]);
            $found=mp_recurring_api($env,'GET','/preapproval/search?'.$query);
            $matches=array_values(array_filter($found['results']??[],fn($r)=>($r['external_reference']??'')===$c['external_reference']));
            if(count($matches)!==1)throw new RuntimeException('Creación no confirmada. Revisá la operación en Mercado Pago; no se duplicará.');
            $r=mp_recurring_api($env,'GET','/preapproval/'.rawurlencode((string)$matches[0]['id']));
        }else{
            // Persistir intención antes de POST. Si falla por incertidumbre, solo recuperar por referencia.
            sql('UPDATE snb_mp_contracts SET creation_attempted_at=NOW() WHERE id=?',[$c['id']]);
            try{$r=mp_recurring_api($env,'POST','/preapproval',$payload,$c['external_reference']);}
            catch(Throwable $e){
                // Un 400/401/403 explícito no creó contrato; conserva referencia y permite corregir credencial/datos.
                if(in_array((int)$e->getCode(),[400,401,403,422],true))sql('UPDATE snb_mp_contracts SET creation_attempted_at=NULL WHERE id=? AND remote_id IS NULL',[$c['id']]);
                throw $e;
            }
        }
        if(!mp_contract_matches($c,$r)||!mp_checkout_url_valid((string)($r['init_point']??'')))throw new RuntimeException('La suscripción retornada no coincide con el contrato local.');
        $url=$r['init_point']; $remote=(string)$r['id'];$status=$r['status'];
        db()->beginTransaction();try{
            sql('UPDATE snb_mp_contracts SET remote_id=?,checkout_url=?,status=?,active_tenant=CASE WHEN ?="cancelled" THEN NULL ELSE active_tenant END WHERE id=?',[$remote,$url,$status,$status,$c['id']]);
            sql('UPDATE payments SET checkout_url=?,method=? WHERE id=?',[$url,$env==='test'?'mp_test':'mercadopago',$id]);
            audit('subscription.checkout',['contract_id'=>(int)$c['id'],'environment'=>$env],$t);
            db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
        return ['url'=>$url,'preapproval_id'=>$remote,'status'=>$status];
    });
}
function mp_notice_once(array $c,string $event,string $title,string $body): void {
    if($c['environment']!=='production')return;
    $tenant=(int)$c['tenant_id'];$key=hash('sha256',$tenant.':'.$event);
    $ids=[];
    foreach(sql('SELECT m.user_id,m.roles FROM memberships m JOIN users u ON u.id=m.user_id AND u.active=1 WHERE m.tenant_id=?',[$tenant])->fetchAll() as $m){
        $roles=json_decode($m['roles'],true)?:[];
        if(array_intersect($roles,['admin','accountant']))$ids[]=(int)$m['user_id'];
    }
    if(!$ids)return;
    if(!sql('INSERT IGNORE INTO snb_billing_alerts(event_key,tenant_id) VALUES(?,?)',[$key,$tenant])->rowCount())return;
    sql("INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,'notice',?,?)",[$tenant,json(['title'=>$title,'body'=>$body,'target'=>'Personal','course_id'=>'','published'=>true,'recipient_ids'=>$ids]),($c['payer_user_id']??$ids[0])]);
}
function mp_webhook_audit(array $c,string $action,array $detail): void {
    sql('INSERT INTO audit(tenant_id,user_id,action,detail) VALUES(?,?,?,?)',[$c['tenant_id'],$c['payer_user_id'],$action,json($detail)]);
}
function mp_refresh_contract(array $c,?array $r=null): array {
    if(empty($c['remote_id']))throw new RuntimeException('Todavía no hay un contrato remoto.');
    $r??=mp_recurring_api($c['environment'],'GET','/preapproval/'.rawurlencode($c['remote_id']));
    if(!mp_contract_matches($c,$r))throw new RuntimeException('El contrato remoto no coincide con las condiciones autorizadas.');
    $next=mp_iso_date($r['next_payment_date']??null);
    $status=$r['status'];
    db()->beginTransaction();try{
        $current=sql('SELECT * FROM snb_mp_contracts WHERE id=? FOR UPDATE',[$c['id']])->fetch();
        if($current['status']==='cancelled'&&$status!=='cancelled')throw new RuntimeException('Estado remoto inconsistente.');
        sql("UPDATE snb_mp_contracts SET status=?,next_debit_at=?,active_tenant=CASE WHEN ?='cancelled' THEN NULL ELSE active_tenant END WHERE id=?",[$status,$next,$status,$c['id']]);
        if($current['status']!==$status){
            mp_webhook_audit($c,'subscription.status',['contract_id'=>(int)$c['id'],'status'=>$status]);
            mp_notice_once($c,'contract-status:'.$c['id'].':'.$status.':'.($r['last_modified']??$r['date_created']??''),'Estado de suscripción actualizado','Mercado Pago informó: '.(['pending'=>'Pendiente de autorización','authorized'=>'Autorizada para próximos débitos','paused'=>'Suspendida','cancelled'=>'Cancelada'][$status]??$status).'. El acceso depende de los períodos efectivamente pagados.');
        }
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    return sql('SELECT * FROM snb_mp_contracts WHERE id=?',[$c['id']])->fetch();
}
function mp_process_invoice(array $c,array $inv): array {
    $iid=(string)($inv['id']??'');if(!mp_provider_id_valid($iid))throw new RuntimeException('ID de factura inválido.');
    return mp_with_lock('invoice:'.$c['id'].':'.$iid,function()use($c,$iid){
        $fresh=mp_recurring_api($c['environment'],'GET','/authorized_payments/'.rawurlencode($iid));
        if((string)($fresh['id']??'')!==$iid)throw new RuntimeException('Factura inconsistente.');
        return mp_process_invoice_verified($c,$fresh);
    });
}
function mp_process_invoice_verified(array $c,array $inv): array {
    if(!mp_invoice_matches($c,$inv))throw new RuntimeException('La factura no coincide con el contrato.');
    $invoiceId=(string)$inv['id'];
    $pid=(string)($inv['payment']['id']??'');
    $invoiceStatus=(string)($inv['status']??'');
    if(!in_array($invoiceStatus,['scheduled','recycling','processed','cancelled'],true))throw new RuntimeException('Estado de factura desconocido.');
    $status=$invoiceStatus==='cancelled'?'cancelled':'pending';$pay=null;
    if($pid!==''){
        if(!ctype_digit($pid)||strlen($pid)>30)throw new RuntimeException('Identificador de pago inválido.');
        $pay=mp_recurring_api($c['environment'],'GET','/v1/payments/'.rawurlencode($pid));
        if(!mp_payment_matches($c,$inv,$pay))throw new RuntimeException('El pago no coincide con el contrato o el entorno.');
        $status=(string)($pay['status']??'');
        if(!in_array($status,['approved','rejected','pending','in_process','authorized','cancelled','refunded','charged_back','in_mediation'],true))throw new RuntimeException('Estado de pago desconocido.');
        if($status==='approved'&&mp_decimal_cents($pay['transaction_amount_refunded']??0)>0)$status='refunded';
    }
    $debit=mp_iso_date($inv['debit_date']??null);
    $debit=$debit?substr($debit,0,10):null;
    if($status==='approved'&&!$debit)throw new RuntimeException('La factura aprobada no informa fecha de débito.');
    $end=$debit?mp_coverage_end($debit,(int)$c['months']):null;
    db()->beginTransaction();
    try{
        // Lock tenant first: serialize entitlement changes with other administration actions.
        sql('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$c['tenant_id']]);
        $c=sql('SELECT * FROM snb_mp_contracts WHERE id=? FOR UPDATE',[$c['id']])->fetch();
        $prior=sql('SELECT * FROM snb_mp_charges WHERE contract_id=? AND invoice_id=? FOR UPDATE',[$c['id'],$invoiceId])->fetch();
        if($pid!==''&&sql('SELECT 1 FROM snb_mp_charges WHERE contract_id=? AND payment_remote_id=? AND invoice_id<>?',[$c['id'],$pid,$invoiceId])->fetchColumn())throw new RuntimeException('El pago pertenece a otra factura.');
        if($prior&&$prior['credited_at']&&$pid!==$prior['payment_remote_id'])throw new RuntimeException('La factura ya fue acreditada con otro identificador.');
        sql('INSERT INTO snb_mp_charges(contract_id,invoice_id,payment_remote_id,amount,currency,debit_date,invoice_status,payment_status) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE payment_remote_id=VALUES(payment_remote_id),invoice_status=VALUES(invoice_status),payment_status=VALUES(payment_status),debit_date=VALUES(debit_date)',[$c['id'],$invoiceId,$pid?:null,$c['amount'],$c['currency'],$debit,$invoiceStatus,$status]);
        if($status==='approved'&&$c['environment']==='production'&&empty($prior['credited_at'])){
            $payment=sql('SELECT * FROM payments WHERE id=? FOR UPDATE',[$c['payment_id']])->fetch();
            $snapshot=json_decode($payment['plan_snapshot']??'',true);
            if(!$snapshot||!isset($snapshot['months'])||(int)$snapshot['months']!==(int)$c['months'])throw new RuntimeException('Condiciones de pago locales inválidas.');
            $date=mp_iso_date($pay['date_approved']??null)??date('Y-m-d H:i:s');
            // Cada factura tiene su propio registro y referencia única; el primer cobro utiliza el pago original.
            if(empty($payment['mp_payment_id'])){
                sql("UPDATE payments SET status='paid',method='mercadopago',mp_payment_id=?,paid_at=? WHERE id=? AND status IN ('pending','rejected')",[$pid,$date,$payment['id']]);
            }else{
                $ref='REC-'.hash('sha256',$c['environment'].':'.$c['remote_id'].':'.$invoiceId);
                sql("INSERT INTO payments(tenant_id,owner_id,purpose,plan_id,payer_user_id,amount,currency,status,method,reference,mp_payment_id,request_key,plan_snapshot,paid_at) VALUES(?,0,'subscription',?,?,?,?, 'paid','mercadopago',?,?,?,?,?)",[$c['tenant_id'],$c['plan_id'],$c['payer_user_id'],$c['amount'],$c['currency'],$ref,$pid,$ref,$payment['plan_snapshot'],$date]);
            }
            $eligible=($snapshot['max_students']??null)===null||student_count((int)$c['tenant_id'])<=(int)$snapshot['max_students'];
            $existing=sql('SELECT * FROM subscriptions WHERE tenant_id=? FOR UPDATE',[$c['tenant_id']])->fetch();
            $applied=0;
            if($eligible&&(!$existing||$existing['ends_on']<$end||($existing['ends_on']===$end&&$existing['status']!=='active'))){
                if(!$existing||$existing['status']==='active'||$existing['ends_on']<date('Y-m-d')){
                    $start=$existing&&(int)$existing['plan_id']===(int)$c['plan_id']&&$existing['ends_on']>=(new DateTimeImmutable($debit))->modify('-1 day')->format('Y-m-d')?$existing['starts_on']:$debit;
                    sql("INSERT INTO subscriptions(tenant_id,plan_id,starts_on,ends_on,status) VALUES(?,?,?,?,'active') ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),starts_on=VALUES(starts_on),ends_on=VALUES(ends_on),status='active'",[$c['tenant_id'],$c['plan_id'],$start,$end]);
                    $applied=1;
                }
            }
            sql('UPDATE snb_mp_charges SET credited_at=NOW(),coverage_end=?,entitlement_applied=? WHERE contract_id=? AND invoice_id=?',[$end,$applied,$c['id'],$invoiceId]);
            sql('UPDATE snb_mp_contracts SET last_paid_at=GREATEST(COALESCE(last_paid_at,?),?),last_credited_end=GREATEST(COALESCE(last_credited_end,?),?) WHERE id=?',[$date,$date,$end,$end,$c['id']]);
            mp_webhook_audit($c,'subscription.payment_approved',['contract_id'=>(int)$c['id'],'invoice_id'=>$invoiceId,'access_updated'=>(bool)$applied]);
            mp_notice_once($c,'invoice:'.$invoiceId.':approved','Pago aprobado por Mercado Pago',$eligible?'Cobro recurrente acreditado. Período confirmado hasta '.$end.'.':'Cobro acreditado. La matrícula supera el cupo contratado; requiere revisión.');
        } elseif($status==='approved'&&$c['environment']==='test'&&empty($prior['credited_at'])){
            // Simulación de proveedor: nunca activa una institución ni registra ingresos reales.
            sql('UPDATE snb_mp_charges SET credited_at=NOW(),coverage_end=? WHERE contract_id=? AND invoice_id=?',[$end,$c['id'],$invoiceId]);
            mp_webhook_audit($c,'subscription.test_approved',['contract_id'=>(int)$c['id'],'invoice_id'=>$invoiceId]);
        }
        if(in_array($status,['rejected','cancelled','refunded','charged_back'],true)&&(!$prior||$prior['payment_status']!==$status)){
            mp_webhook_audit($c,'subscription.payment_'.$status,['contract_id'=>(int)$c['id'],'invoice_id'=>$invoiceId]);
            mp_notice_once($c,'invoice:'.$invoiceId.':'.$status,'Novedad de cobro recurrente','Mercado Pago informó: '.(['rejected'=>'Pago rechazado','cancelled'=>'Cobro cancelado','refunded'=>'Pago reembolsado','charged_back'=>'Contracargo'][$status]).'. Revisá el historial de suscripciones.');
            if($c['environment']==='production'&&in_array($status,['refunded','charged_back'],true)&&!empty($prior['credited_at'])){
                sql('UPDATE payments SET status=? WHERE tenant_id=? AND mp_payment_id=?',[$status,$c['tenant_id'],$pid]);
                // Solo modificar la cobertura que esta factura efectivamente otorgó. Nunca revocar períodos posteriores ni otro plan.
                if(!empty($prior['entitlement_applied'])&&$prior['coverage_end']){
                    $valid=sql("SELECT coverage_end,debit_date FROM snb_mp_charges WHERE contract_id=? AND payment_status='approved' AND credited_at IS NOT NULL ORDER BY coverage_end DESC,id DESC LIMIT 1",[$c['id']])->fetch();
                    sql('UPDATE snb_mp_contracts SET last_credited_end=? WHERE id=?',[$valid['coverage_end']??null,$c['id']]);
                    if($valid&&$valid['coverage_end']>=date('Y-m-d')){
                        sql("UPDATE subscriptions SET starts_on=LEAST(starts_on,?),ends_on=? WHERE tenant_id=? AND plan_id=? AND ends_on=? AND status='active'",[$valid['debit_date'],$valid['coverage_end'],$c['tenant_id'],$c['plan_id'],$prior['coverage_end']]);
                    }else{
                        sql("UPDATE subscriptions SET status='suspended' WHERE tenant_id=? AND plan_id=? AND ends_on=? AND status='active'",[$c['tenant_id'],$c['plan_id'],$prior['coverage_end']]);
                    }
                }
            }
        }
        $latest=sql('SELECT payment_status FROM snb_mp_charges WHERE contract_id=? ORDER BY COALESCE(debit_date,DATE(updated_at)) DESC,id DESC LIMIT 1',[$c['id']])->fetchColumn();
        sql('UPDATE snb_mp_contracts SET payment_status=? WHERE id=?',[$latest?:'pending',$c['id']]);
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    return ['status'=>$status,'invoice_id'=>$invoiceId,'accredited'=>$status==='approved'&&$c['environment']==='production'];
}
function mp_sync_contract(array $c): array {
    $c=mp_with_lock('contract:'.$c['id'],fn()=>mp_refresh_contract($c));
    $limit=50;$offset=0;$count=0;
    do{
        $query=http_build_query(['preapproval_id'=>$c['remote_id'],'limit'=>$limit,'offset'=>$offset]);
        $data=mp_recurring_api($c['environment'],'GET','/authorized_payments/search?'.$query);
        $result=$data['results']??null;
        if(!is_array($result))throw new RuntimeException('Respuesta de cobros desconocida.');
        foreach($result as $invoice){
            // Obtener recurso actual (la lista puede contener estados anteriores).
            $invoiceId=(string)($invoice['id']??'');
            if(!mp_provider_id_valid($invoiceId))continue;
            mp_process_invoice($c,$invoice);$count++;
        }
        $offset+=count($result);
        $total=(int)($data['paging']['total']??$offset);
    }while(count($result)===$limit&&$offset<$total&&$offset<500);
    $c=sql('SELECT * FROM snb_mp_contracts WHERE id=?',[$c['id']])->fetch();
    return ['ok'=>true,'status'=>$c['status'],'payment_status'=>$c['payment_status'],'accredited'=>$c['environment']==='production'&&$c['payment_status']==='approved','invoices_checked'=>$count,'more'=>$offset<$total];
}
function mp_contract_management(array $c,string $action): array {
    if($action==='sync')return mp_sync_contract($c);
    $map=['pause'=>'paused','resume'=>'authorized','cancel'=>'cancelled'];
    if(!isset($map[$action]))fail('Acción inválida.',422);
    return mp_with_lock('contract:'.$c['id'],function()use($c,$action,$map){
        $c=mp_refresh_contract($c);$status=$map[$action];
        if($c['status']===$status)return ['ok'=>true,'status'=>$status];
        $allowed=['pending'=>['cancelled'],'authorized'=>['paused','cancelled'],'paused'=>['authorized','cancelled'],'cancelled'=>[]];
        if(!in_array($status,$allowed[$c['status']]??[],true))fail('La transición no está permitida. Solo el pagador autoriza una suscripción pendiente.',409);
        $r=mp_recurring_api($c['environment'],'PUT','/preapproval/'.rawurlencode($c['remote_id']),['status'=>$status]);
        $c=mp_refresh_contract($c,$r);
        if($c['status']!==$status)throw new RuntimeException('Mercado Pago no confirmó el cambio.');
        audit('subscription.changed',['contract_id'=>(int)$c['id'],'status'=>$status],(int)$c['tenant_id']);
        return ['ok'=>true,'status'=>$status];
    });
}
function mp_contract_lookup(string $env,string $remote,?array $r=null): ?array {
    if(!mp_provider_id_valid($remote))throw new RuntimeException('ID de suscripción inválido.');
    $c=sql('SELECT * FROM snb_mp_contracts WHERE environment=? AND remote_id=?',[$env,$remote])->fetch();
    if($c)return $c;
    // Recuperar creación cuya respuesta se perdió, solo por referencia aleatoria reservada localmente.
    $r??=mp_recurring_api($env,'GET','/preapproval/'.rawurlencode($remote));
    $ref=(string)($r['external_reference']??'');
    if(!mp_provider_id_valid($ref))return null;
    $c=sql('SELECT * FROM snb_mp_contracts WHERE environment=? AND external_reference=? AND creation_attempted_at IS NOT NULL',[$env,$ref])->fetch();
    if(!$c||($r['id']??'')!==$remote||!mp_contract_matches($c,$r)||!mp_checkout_url_valid((string)($r['init_point']??'')))return null;
    db()->beginTransaction();try{
        $c=sql('SELECT * FROM snb_mp_contracts WHERE id=? FOR UPDATE',[$c['id']])->fetch();
        if(!empty($c['remote_id'])&&$c['remote_id']!==$remote)throw new RuntimeException('Contrato ya vinculado a otra suscripción.');
        sql('UPDATE snb_mp_contracts SET remote_id=?,checkout_url=? WHERE id=?',[$remote,$r['init_point'],$c['id']]);
        sql('UPDATE payments SET checkout_url=?,method=? WHERE id=? AND status IN ("pending","rejected")',[$r['init_point'],$env==='production'?'mercadopago':'mp_test',$c['payment_id']]);
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    return sql('SELECT * FROM snb_mp_contracts WHERE id=?',[$c['id']])->fetch();
}
function mp_webhook_dispatch(string $env,string $topic,string $id): void {
    if($topic==='subscription_preapproval'){
        $r=mp_recurring_api($env,'GET','/preapproval/'.rawurlencode($id));
        $c=mp_contract_lookup($env,$id,$r);
        if($c)mp_with_lock('contract:'.$c['id'],fn()=>mp_refresh_contract($c));
    }elseif($topic==='subscription_authorized_payment'){
        $inv=mp_recurring_api($env,'GET','/authorized_payments/'.rawurlencode($id));
        if((string)($inv['id']??'')!==$id)throw new RuntimeException('Factura inconsistente.');
        $c=mp_contract_lookup($env,(string)($inv['preapproval_id']??''));
        if($c)mp_process_invoice($c,$inv);
    }elseif($topic==='payment'){
        if(!ctype_digit($id))throw new RuntimeException('ID de pago inválido.');
        $result=mp_recurring_api($env,'GET','/authorized_payments/search?'.http_build_query(['payment_id'=>$id,'limit'=>50]))['results']??null;
        if(!is_array($result))throw new RuntimeException('Resultado de facturas inválido.');
        foreach($result as $row){
            if((string)($row['payment']['id']??'')!==$id)continue;
            $iid=(string)($row['id']??'');if(!mp_provider_id_valid($iid))continue;
            $inv=mp_recurring_api($env,'GET','/authorized_payments/'.rawurlencode($iid));
            if((string)($inv['payment']['id']??'')!==$id)continue;
            $c=mp_contract_lookup($env,(string)($inv['preapproval_id']??''));
            if($c)mp_process_invoice($c,$inv);
        }
    }elseif($topic==='subscription_preapproval_plan'){
        // Se confirma por API el recurso; no sobrescribir precios comerciales desde notificaciones.
        $link=sql('SELECT * FROM snb_mp_plan_links WHERE remote_id=? AND environment=?',[$id,$env])->fetch();
        if(!$link)return;
        $r=mp_recurring_api($env,'GET','/preapproval_plan/'.rawurlencode($id));
        if(($r['id']??'')!==$id||($r['external_reference']??'')!==$link['external_reference'])throw new RuntimeException('Plan remoto inconsistente.');
        $c=mp_cycle_get((int)$link['plan_id'],(int)$link['months']);$a=$r['auto_recurring']??[];
        $match=(int)($a['frequency']??0)===(int)$c['months']&&($a['frequency_type']??'')==='months'&&($a['currency_id']??'')===$c['currency']&&mp_decimal_cents($a['transaction_amount']??null)===mp_decimal_cents(mp_discounted_amount($c));
        sql('UPDATE snb_mp_plan_links SET status=?,synced_at=NOW() WHERE plan_id=? AND months=? AND environment=?',[$match?'synced':'mismatch',$link['plan_id'],$link['months'],$env]);
    }
}
function mp_sub_webhook_route(string $env): never {
    if(!in_array($env,['test','production'],true)||((string)($_GET['owner']??'')!=='0'))fail('No disponible.',404);
    $s=sql('SELECT * FROM snb_mp_credentials WHERE owner_id=0 AND environment=?',[$env])->fetch();
    if(!$s||empty($s['access_token'])||empty($s['webhook_secret']))fail('No disponible.',404);
    $id=$_GET['data_id']??$_GET['data.id']??'';
    if(!is_string($id)||!mp_sub_signature_valid($id,(string)($_SERVER['HTTP_X_SIGNATURE']??''),(string)($_SERVER['HTTP_X_REQUEST_ID']??''),unseal($s['webhook_secret']),time()))fail('Firma de Mercado Pago inválida.',401);
    $body=input();
    $type=$body['type']??$_GET['type']??'';
    if(!is_string($type)||!in_array($type,['subscription_preapproval','subscription_authorized_payment','subscription_preapproval_plan','payment'],true))reply(['ignored'=>true]);
    if(isset($body['data']['id'])&&strcasecmp((string)$body['data']['id'],$id)!==0)fail('Identificador inconsistente.',400);
    if(isset($body['live_mode'])&&$body['live_mode']!==($env==='production'))fail('Entorno de evento inconsistente.',400);
    try{
        $result=mp_handle_webhook_event($env,$type,$id,(string)($_SERVER['HTTP_X_REQUEST_ID']??''));
        reply($result);
    }catch(Throwable $e){error_log('SENUBIA webhook MP: verificación no completada; HTTP '.(int)$e->getCode());fail('No se pudo confirmar todavía. Reintentar.',503);}
}
function mp_handle_webhook_event(string $env,string $type,string $id,string $requestId): array {
    // Called only after request HMAC and environment have been validated.
    $key=hash('sha256',$env.':'.$type.':'.$id.':'.$requestId);
    return mp_with_lock('event:'.$key,function()use($key,$env,$type,$id){
            sql('INSERT IGNORE INTO snb_mp_webhooks(event_key,environment,topic,resource_id) VALUES(?,?,?,?)',[$key,$env,$type,$id]);
            $event=sql('SELECT * FROM snb_mp_webhooks WHERE event_key=?',[$key])->fetch();
            if($event['completed_at'])return ['ok'=>true,'duplicate'=>true];
            if((int)$event['attempts']>=8)throw new RuntimeException('Límite de reintentos de notificación.');
            sql('UPDATE snb_mp_webhooks SET attempts=attempts+1 WHERE event_key=?',[$key]);
            try{mp_webhook_dispatch($env,$type,$id);sql('UPDATE snb_mp_webhooks SET completed_at=NOW(),last_error=NULL WHERE event_key=?',[$key]);}
            catch(Throwable $e){sql('UPDATE snb_mp_webhooks SET last_error=? WHERE event_key=?',['CHECK_FAILED:'.(int)$e->getCode(),$key]);throw $e;}
            return ['ok'=>true];
        });
}
function mp_subscription_maintenance(): array {
    // CLI cron: alertar una sola vez por vencimiento y recuperar estado remoto sin crear cobros.
    $checked=0;$failed=0;
    foreach(sql("SELECT * FROM snb_mp_contracts WHERE remote_id IS NOT NULL AND status IN ('pending','authorized','paused') ORDER BY updated_at ASC LIMIT 50")->fetchAll() as $c){
        try{mp_sync_contract($c);$checked++;}
        catch(Throwable){$failed++;}
    }
    foreach(sql("SELECT s.tenant_id,s.ends_on,c.payer_user_id,'production' AS environment FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id AND t.active=1 LEFT JOIN snb_mp_contracts c ON c.active_tenant=s.tenant_id WHERE s.status='active' AND s.starts_on<=CURDATE() AND s.ends_on BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 3 DAY)")->fetchAll() as $c){
        db()->beginTransaction();try{
            mp_notice_once($c,'expiry:'.$c['ends_on'],'Próximo vencimiento de SENUBIA','El período actual vence el '.$c['ends_on'].'. Revisá el estado de renovación.');
            db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();$failed++;}
    }
    return ['checked'=>$checked,'failed'=>$failed];
}
