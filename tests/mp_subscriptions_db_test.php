<?php
// Run only with an isolated QA DB config and explicit expected QA database name.
// All tables are TEMPORARY on one connection. api_mp below is a sealed in-process
// fixture; no HTTP implementation exists in this test, no actual charge is possible.
if(PHP_SAPI!=='cli'||$argc!==3)throw new RuntimeException('Uso: php tests/mp_subscriptions_db_test.php /ruta/qa/storage/config.php nombre_db_qa');
date_default_timezone_set('America/Argentina/Tucuman');
$cfg=require $argv[1];
if(!is_array($cfg)||($cfg['db_name']??'')!==$argv[2]||!preg_match('/qa|test|fixture/i',$argv[2]))throw new RuntimeException('Base no identificada como QA; prueba bloqueada.');
$pdo=new PDO('mysql:host='.$cfg['db_host'].';port='.$cfg['db_port'].';dbname='.$cfg['db_name'].';charset=utf8mb4',$cfg['db_user'],$cfg['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
unset($cfg);
function db():PDO{global $pdo;return $pdo;}
function sql(string $q,array $p=[]):PDOStatement{$s=db()->prepare($q);$s->execute($p);return $s;}
function json(mixed $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
function unseal(?string $s):string{return (string)$s;}
function student_count(int $t):int{return 0;}
$provider=[];$mockCalls=0;
function api_mp(string $method,string $path,string $token,?array $body=null,string $idempotency=""):array{
    global $provider,$mockCalls;$mockCalls++;
    if($method!=='GET'||!in_array($token,['MOCK-PROD','MOCK-TEST'],true))throw new RuntimeException('Network/write forbidden in test fixture.');
    if(!isset($provider[$token][$path]))throw new RuntimeException('Fixture not defined: '.$path);
    return $provider[$token][$path];
}
require __DIR__.'/../app/mp_orders.php';
require __DIR__.'/../app/mp_subscriptions.php';
$n=0;
function t(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
function val(string $q,array $p=[]):mixed{return sql($q,$p)->fetchColumn();}
$tables=['tenants','users','memberships','plans','subscriptions','payments','resources','audit','snb_mp_credentials','snb_mp_contracts','snb_mp_charges','snb_mp_webhooks','snb_billing_alerts','snb_mp_plan_links','snb_billing_cycles'];
foreach($tables as $table){
    $original=db()->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
    $ddl=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',(string)$original[1]);
    $ddl=preg_replace('/^\\s*CONSTRAINT .*FOREIGN KEY.*(?:\\n|$)/m','',$ddl);
    $ddl=preg_replace('/,\\s*\\n\\)/', "\n)",$ddl);
    db()->exec($ddl);
    $ddl=db()->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
    if(!str_contains(strtoupper((string)($ddl[1]??'')),'CREATE TEMPORARY TABLE'))throw new RuntimeException('Shadow table not confirmed; stop.');
}
// Earlier isolated QA fixtures may have executed the pre-final migration; alter TEMPORARY only.
foreach(['payer_email'=>'TEXT NULL','start_on'=>'DATE NULL'] as $col=>$ddl)if(!val("SHOW COLUMNS FROM snb_mp_contracts LIKE '$col'"))db()->exec("ALTER TABLE snb_mp_contracts ADD COLUMN $col $ddl");
if(!val("SHOW COLUMNS FROM snb_mp_charges LIKE 'entitlement_applied'"))db()->exec("ALTER TABLE snb_mp_charges ADD COLUMN entitlement_applied TINYINT NOT NULL DEFAULT 0");
const A=910000000001;const B=910000000002;const C=910000000003;const ACTOR=910000000004;const PLAN=910000000005;const OTHER=910000000006;
foreach([A,B,C] as $tenant)sql('INSERT INTO tenants(id,name,slug,active) VALUES(?,?,?,1)',[$tenant,'Fixture '.$tenant,'fixture-'.$tenant]);
foreach([ACTOR,OTHER] as $uid)sql('INSERT INTO users(id,name,email,password_hash,superadmin,active) VALUES(?,?,?,?,0,1)',[$uid,'Fixture user',$uid.'@example.test','fixture-not-a-password']);
foreach([A,B,C] as $tenant){
    sql('INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)',[$tenant,ACTOR,json(['admin','accountant'])]);
    sql('INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)',[$tenant,OTHER,json(['teacher'])]);
}
sql("INSERT INTO plans(id,name,max_students,price,months,enabled) VALUES(?,'Fixture plan',150,100.00,1,1)",[PLAN]);
foreach(['production'=>'MOCK-PROD','test'=>'MOCK-TEST'] as $e=>$credential)sql('INSERT INTO snb_mp_credentials(owner_id,environment,access_token,webhook_secret,enabled,validated_at) VALUES(0,?,?,?,1,NOW())',[$e,$credential,'mock-hmac-secret']);
function seed(int $tenant,string $env,string $remote,string $ref):array{
 $method=$env==='test'?'mp_test':'mercadopago';
 sql("INSERT INTO payments(id,tenant_id,owner_id,purpose,plan_id,payer_user_id,amount,currency,status,method,reference,request_key,plan_snapshot,checkout_url) VALUES(?,?,0,'subscription',?,?,100.00,'ARS','pending',?,?,?,?,?)",[$tenant,$tenant,PLAN,ACTOR,$method,$ref,$ref,json(['months'=>1,'max_students'=>150,'name'=>'Fixture plan']),'https://www.mercadopago.com.ar/subscriptions/checkout?id=fixture']);
 sql("INSERT INTO snb_mp_contracts(id,tenant_id,active_tenant,payment_id,plan_id,payer_user_id,months,amount,currency,environment,external_reference,remote_id,status,payer_email) VALUES(?,?,?,?,?,?,1,100.00,'ARS',?,?,?,'pending','fixture@example.test')",[$tenant,$tenant,$env==='production'?$tenant:null,$tenant,PLAN,ACTOR,$env,$ref,$remote]);
 return sql('SELECT * FROM snb_mp_contracts WHERE id=?',[$tenant])->fetch();
}
$prod=seed(A,'production','mock-contract-A','MOCK-REFERENCE-A');
$test=seed(B,'test','mock-contract-B','MOCK-REFERENCE-B');
function addContract(array $c,string $status):void{
 global $provider;$token=$c['environment']==='test'?'MOCK-TEST':'MOCK-PROD';
 $provider[$token]['/preapproval/'.$c['remote_id']]=['id'=>$c['remote_id'],'external_reference'=>$c['external_reference'],'status'=>$status,'auto_recurring'=>['frequency'=>1,'frequency_type'=>'months','transaction_amount'=>100.00,'currency_id'=>'ARS'],'next_payment_date'=>'2027-02-01T03:00:00Z'];
}
function addInvoice(array $c,string $iid,string $pid,string $date,string $state,float $amount=100.00):void{
 global $provider;$token=$c['environment']==='test'?'MOCK-TEST':'MOCK-PROD';
 $provider[$token]['/authorized_payments/'.$iid]=['id'=>$iid,'preapproval_id'=>$c['remote_id'],'external_reference'=>$c['external_reference'],'currency_id'=>'ARS','transaction_amount'=>$amount,'status'=>'processed','debit_date'=>$date.'T03:00:00Z','payment'=>['id'=>$pid]];
 $provider[$token]['/v1/payments/'.$pid]=['id'=>$pid,'external_reference'=>$c['external_reference'],'currency_id'=>'ARS','transaction_amount'=>$amount,'status'=>$state,'date_approved'=>$date.'T03:00:00Z','live_mode'=>$c['environment']==='production'];
}
function signed(string $env,string $topic,string $id,string $rid):array{
 $ts=time();$sig='ts='.$ts.',v1='.hash_hmac('sha256','id:'.strtolower($id).';request-id:'.$rid.';ts:'.$ts.';','mock-hmac-secret');
 if(!mp_sub_signature_valid($id,$sig,$rid,'mock-hmac-secret',$ts))throw new RuntimeException('Fixture signature invalid.');
 return mp_handle_webhook_event($env,$topic,$id,$rid);
}
addContract($prod,'authorized');
t(signed('production','subscription_preapproval',$prod['remote_id'],'event-auth')['ok']===true,'webhook de autorización firmado procesado');
t(val('SELECT status FROM snb_mp_contracts WHERE id=?',[A])==='authorized'&&(int)val('SELECT COUNT(*) FROM subscriptions WHERE tenant_id=?',[A])===0,'autorización sin débito NO activa la institución');
addInvoice($prod,'991','700001','2027-01-01','approved');
t(signed('production','subscription_authorized_payment','991','evt-A-1')['ok']===true,'factura aprobada verificada por mock de API');
t(val('SELECT status FROM payments WHERE id=?',[A])==='paid'&&val('SELECT ends_on FROM subscriptions WHERE tenant_id=?',[A])==='2027-01-31','primer cobro activa el período correcto');
$before=$mockCalls;$dup=signed('production','subscription_authorized_payment','991','evt-A-1');
t(!empty($dup['duplicate'])&&$mockCalls===$before,'webhook idéntico duplicado sin nueva consulta ni crédito');
t(signed('production','subscription_authorized_payment','991','evt-A-2')['ok']===true,'webhook nuevo de factura repetida');
t((int)val("SELECT COUNT(*) FROM payments WHERE tenant_id=? AND status='paid'",[A])===1&&val('SELECT ends_on FROM subscriptions WHERE tenant_id=?',[A])==='2027-01-31','factura repetida no duplica pago ni extiende vencimiento');
addInvoice($prod,'992','700002','2027-02-01','rejected');
signed('production','subscription_authorized_payment','992','evt-A-rejected');
t(val("SELECT payment_status FROM snb_mp_charges WHERE contract_id=? AND invoice_id='992'",[A])==='rejected'&&val('SELECT ends_on FROM subscriptions WHERE tenant_id=?',[A])==='2027-01-31','pago rechazado no extiende el acceso');
t(val('SELECT payment_status FROM snb_mp_contracts WHERE id=?',[A])==='rejected','estado de rechazo visible para próximo débito');
addInvoice($prod,'992','700003','2027-02-01','approved');
signed('production','subscription_authorized_payment','992','evt-A-renewed');
t((int)val("SELECT COUNT(*) FROM payments WHERE tenant_id=? AND status='paid'",[A])===2&&val('SELECT ends_on FROM subscriptions WHERE tenant_id=?',[A])==='2027-02-28','renovación aprobada registra nuevo cobro y período');
addInvoice($prod,'992','700003','2027-02-01','refunded');
signed('production','subscription_authorized_payment','992','evt-A-refund');
t(val("SELECT status FROM payments WHERE mp_payment_id='700003'")==='refunded'&&val('SELECT ends_on FROM subscriptions WHERE tenant_id=?',[A])==='2027-01-31','reembolso conserva solo cobertura previamente válida');
addInvoice($prod,'993','700004','2027-03-01','approved',999.00);
try{signed('production','subscription_authorized_payment','993','evt-A-invalid');t(false,'importe alterado bloqueado');}catch(RuntimeException $e){if(str_starts_with($e->getMessage(),'FAIL'))throw $e;t(true,'importe alterado bloqueado');}
$key=hash('sha256','production:subscription_authorized_payment:993:evt-A-invalid');
t((int)val('SELECT attempts FROM snb_mp_webhooks WHERE event_key=?',[$key])===1&&val('SELECT completed_at FROM snb_mp_webhooks WHERE event_key=?',[$key])===null,'fallo registra intento y deja evento para reintento');
t((int)val("SELECT COUNT(*) FROM snb_mp_charges WHERE contract_id=? AND invoice_id='993'",[A])===0,'importe alterado no afecta facturas ni acceso');
addInvoice($prod,'993','700004','2027-03-01','rejected');
signed('production','subscription_authorized_payment','993','evt-A-invalid');
t((int)val('SELECT attempts FROM snb_mp_webhooks WHERE event_key=?',[$key])===2&&val('SELECT completed_at IS NOT NULL FROM snb_mp_webhooks WHERE event_key=?',[$key])==1,'reintento controlado completa evento corregido');
addContract($test,'authorized');
signed('test','subscription_preapproval',$test['remote_id'],'evt-B-authorized');
addInvoice($test,'994','700005','2027-01-01','approved');
signed('test','subscription_authorized_payment','994','evt-B-approved');
t(val("SELECT payment_status FROM snb_mp_charges WHERE contract_id=? AND invoice_id='994'",[B])==='approved','pago sandbox simulado registrado en historial de ensayo');
t((int)val('SELECT COUNT(*) FROM subscriptions WHERE tenant_id=?',[B])===0&&val('SELECT status FROM payments WHERE id=?',[B])==='pending','sandbox simulado jamás acredita una institución ni registra ingreso');
$ts=time();$sig='ts='.$ts.',v1='.str_repeat('0',64);
t(!mp_sub_signature_valid('991',$sig,'invalid','mock-hmac-secret',$ts),'firma webhook maliciosa rechazada');
sql("UPDATE snb_mp_contracts SET status='cancelled',active_tenant=NULL");
sql("INSERT INTO subscriptions(tenant_id,plan_id,starts_on,ends_on,status) VALUES(?,?,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 1 DAY),'active')",[C,PLAN]);
$before=$mockCalls;mp_subscription_maintenance();mp_subscription_maintenance();
t($before===$mockCalls,'mantenimiento sin contratos activos no hace consultas al proveedor');
t((int)val("SELECT COUNT(*) FROM snb_billing_alerts WHERE tenant_id=?",[C])===1,'alerta manual/transferencia de vencimiento deduplicada');
$notice=json_decode((string)val("SELECT data FROM resources WHERE tenant_id=? AND kind='notice'",[C]),true);
t($notice['recipient_ids']===[ACTOR],'aviso de vencimiento solo para administración/contabilidad');
echo "OK: $n pruebas SQL reales sobre tablas TEMPORARY, $mockCalls llamadas mock en memoria, 0 HTTP, 0 cobros y 0 escrituras permanentes.".PHP_EOL;
