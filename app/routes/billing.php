<?php
// Controlador billing; incluido únicamente por public/api.php.
if ($action === "payment_settings") {
    $own = owner();
    if ($own === 0) mp_recurring_settings_route($method);
    if ($method === "GET") {
        $s = sql(
            "SELECT mp_enabled,mp_token,mp_webhook_secret FROM payment_settings WHERE owner_id=?",
            [$own],
        )->fetch();
        reply([
            "enabled" => (bool) ($s["mp_enabled"] ?? false),
            "api" => "orders",
            "has_token" => !empty($s["mp_token"]),
            "has_secret" => !empty($s["mp_webhook_secret"]),
            "webhook" =>
                rtrim(config()["base_url"],"/") . "/api.php?action=webhook&owner=" . $own,
        ]);
    }
    $b = input();
    $old = sql("SELECT * FROM payment_settings WHERE owner_id=?", [
        $own,
    ])->fetch();
    if (!is_string($b["token"] ?? "") || !is_string($b["secret"] ?? "")) {
        fail("Credenciales inválidas.", 422);
    }
    $token = trim($b["token"] ?? "");
    $secret = trim($b["secret"] ?? "");
    $enabled = !empty($b["enabled"]) ? 1 : 0;
    if (
        strlen($token) > 1000 ||
        strlen($secret) > 1000 ||
        preg_match('/[\\x00-\\x20\\x7f]/', $token) || preg_match('/[\\x00-\\x20\\x7f]/', $secret)
    ) {
        fail("Credencial inválida.");
    }
    if (
        $enabled &&
        ((!$token && empty($old["mp_token"])) ||
            (!$secret && empty($old["mp_webhook_secret"])))
    ) {
        fail("Configurá Access Token y secreto de Webhook.");
    }
    if ($enabled) {
        $effective = $token !== "" ? $token : unseal($old["mp_token"] ?? "");
        if (!str_starts_with($effective, "APP_USR-")) {
            fail("Usá el Access Token de producción de SENUBIA PWA en Mercado Pago Developers, no la Public Key ni una credencial de prueba.", 422);
        }
        // Consulta de solo lectura, con una referencia aleatoria que no pertenece a una venta.
        $query = http_build_query([
            "begin_date" => gmdate("Y-m-d\\TH:i:s\\Z", time() - 3600),
            "end_date" => gmdate("Y-m-d\\TH:i:s\\Z"),
            "external_reference" => "SENUBIA-CHECK-" . bin2hex(random_bytes(12)),
            "offset" => 0,
            "limit" => 1,
        ], "", "&", PHP_QUERY_RFC3986);
        try {
            $check = api_mp("GET", "/v1/orders?" . $query, $effective);
            if (!isset($check["data"]) || !is_array($check["data"]) || !isset($check["paging"]) || !is_array($check["paging"])) {
                throw new RuntimeException("Respuesta de Orders no reconocida.");
            }
        } catch (RuntimeException $error) {
            $http = $error->getCode();
            if ($http === 401) {
                fail("Mercado Pago rechazó el Access Token (401). En SENUBIA PWA, copiá el Access Token de Producción, no la Public Key ni las credenciales de prueba.", 422);
            }
            if ($http === 403) {
                fail("Mercado Pago rechazó el acceso a Orders (403). Verificá que hayas copiado el Access Token de producción (no la Public Key), que la aplicación use Checkout Pro con API de Orders y tenga permisos vigentes.", 422);
            }
            if ($http === 429) {
                fail("Mercado Pago limitó temporalmente las consultas. Esperá unos minutos y volvé a intentar.", 503);
            }
            if (!$http || $http >= 500) {
                fail("No se pudo comprobar la conexión con Mercado Pago. Volvé a intentar más tarde; la configuración no fue modificada.", 502);
            }
            fail("Mercado Pago no pudo validar la consulta a Orders (HTTP " . $http . "). La configuración previa no fue modificada.", 422);
        }
    }
    sql(
        "INSERT INTO payment_settings(owner_id,mp_token,mp_webhook_secret,mp_enabled) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE mp_token=VALUES(mp_token),mp_webhook_secret=VALUES(mp_webhook_secret),mp_enabled=VALUES(mp_enabled)",
        [
            $own,
            $token !== "" ? seal($token) : $old["mp_token"] ?? "",
            $secret !== "" ? seal($secret) : $old["mp_webhook_secret"] ?? "",
            $enabled,
        ],
    );
    audit("payment.settings", ["owner_id" => $own]);
    reply(["ok" => true]);
}
if ($action === "banks") {
    $own = owner();
    if ($method === "GET") {
        reply(
            sql("SELECT * FROM bank_accounts WHERE owner_id=? ORDER BY id", [
                $own,
            ])->fetchAll(),
        );
    }
    $b = input();
    $id = (int) ($b["id"] ?? 0);
    foreach (["bank", "holder", "cbu", "alias"] as $f) {
        if (strlen(trim($b[$f] ?? "")) > 160) {
            fail("Dato bancario demasiado largo.");
        }
    }
    if (
        empty($b["bank"]) ||
        empty($b["holder"]) ||
        !preg_match('/^\d{22}$/', $b["cbu"] ?? "")
    ) {
        fail("Banco, titular y CBU/CVU de 22 dígitos requeridos.");
    }
    $logo = (int) ($b["logo_file_id"] ?? 0);
    if (
        $logo &&
        !sql(
            "SELECT id FROM files WHERE id=? AND tenant_id=? AND purpose='logo' AND user_id=? AND mime IN ('image/png','image/jpeg','image/webp')",
            [$logo, $own, user()["id"]],
        )->fetch()
    ) {
        fail("Logo inválido.");
    }
    $values = [
        $b["bank"],
        $b["holder"],
        $b["cbu"],
        $b["alias"] ?? "",
        $logo ?: null,
        !empty($b["active"]) ? 1 : 0,
    ];
    if ($id) {
        sql(
            "UPDATE bank_accounts SET bank=?,holder=?,cbu=?,alias=?,logo_file_id=?,active=? WHERE id=? AND owner_id=?",
            [...$values, $id, $own],
        );
    } else {
        sql(
            "INSERT INTO bank_accounts(bank,holder,cbu,alias,logo_file_id,active,owner_id) VALUES(?,?,?,?,?,?,?)",
            [...$values, $own],
        );
        $id = (int) db()->lastInsertId();
    }
    audit("bank.saved", ["id" => $id, "owner_id" => $own]);
    reply(["id" => $id]);
}
if ($action === "payments") {
    if ($method === "GET") {
        if (($_GET["scope"] ?? "") === "platform") {
            super();
            reply(
                sql(
                    "SELECT p.*,t.name AS tenant_name FROM payments p JOIN tenants t ON t.id=p.tenant_id WHERE p.owner_id=0 ORDER BY p.id DESC",
                )->fetchAll(),
            );
        }
        $rows = sql(
            "SELECT * FROM payments WHERE tenant_id=? ORDER BY id DESC",
            [tid()],
        )->fetchAll();
        reply(array_values(array_filter($rows, "payment_access")));
    }
    $b = input();
    $purpose = $b["purpose"] ?? "";
    $key = $b["request_key"] ?? "";
    if (!preg_match('/^[a-zA-Z0-9-]{16,80}$/', $key)) {
        fail("Identificador de operación inválido.");
    }
    $prior = sql(
        "SELECT * FROM payments WHERE payer_user_id=? AND request_key=?",
        [user()["id"], $key],
    )->fetch();
    if ($prior) {
        if (!payment_access($prior)) {
            fail("Operación ajena.", 403);
        }
        if($prior["purpose"]!==$purpose || ($purpose==="subscription"&&(int)$prior["plan_id"]!==(int)($b["plan_id"]??0)) || ($purpose==="fee"&&(int)$prior["resource_id"]!==(int)($b["resource_id"]??0)))fail("Identificador reutilizado en otra operación.",409);
        if($purpose==="subscription"&&isset($b["months"])&&(int)(json_decode($prior["plan_snapshot"]??"{}",true)["months"]??0)!==(int)$b["months"])fail("Identificador reutilizado en otro ciclo.",409);
        reply($prior);
    }
    $plan = null;
    $resource = null;
    $snapshot = null;
    $currency = "ARS";
    $own = tid();
    if(!empty(setting("demo:".$own)["created"]))fail("Los cobros reales están deshabilitados en la institución DEMO.",403);
    if ($purpose === "subscription") {
        permit(["admin", "accountant"]);
        $plan = sql("SELECT * FROM plans WHERE id=? AND enabled=1", [
            (int) ($b["plan_id"] ?? 0),
        ])->fetch();
        if (!$plan) {
            fail("Plan no disponible.");
        }
        if (
            $plan["max_students"] !== null &&
            student_count(tid()) > (int) $plan["max_students"]
        ) {
            fail("El plan no cubre los alumnos activos.");
        }
        $months=(int)($b["months"]??$plan["months"]);
        if(!isset(mp_cycle_names()[$months]))fail("Ciclo inválido.");
        try{$cycle=mp_cycle_get((int)$plan["id"],$months);$amount=mp_discounted_amount($cycle);}
        catch(Throwable){fail("El ciclo aún no tiene precio configurado.",422);}
        if(!$cycle["enabled"]||!$cycle["plan_enabled"])fail("Ciclo no disponible.",422);
        $currency=$cycle["currency"];
        $own = 0;
        $snapshot = json([
            "name" => $plan["name"],
            "months" => $months,
            "currency" => $currency,
            "price" => $cycle["price"],
            "discount" => $cycle["discount"],
            "max_students" =>
                $plan["max_students"] === null
                    ? null
                    : (int) $plan["max_students"],
        ]);
    } elseif ($purpose === "fee") {
        $resource = resource((int) ($b["resource_id"] ?? 0), "fee");
        if (!can_read($resource)) {
            fail("Sin acceso a la cuota.", 403);
        }
        $amount = $resource["data"]["amount"];
        if (
            sql(
                "SELECT id FROM payments WHERE tenant_id=? AND resource_id=? AND purpose='fee' AND status='paid'",
                [tid(), $resource["id"]],
            )->fetch()
        ) {
            fail("Esta cuota ya está pagada.");
        }
    } else {
        fail("Concepto inválido.");
    }
    if ((float) $amount <= 0) {
        fail("El importe debe ser mayor a cero.");
    }
    $ref = "SENUBIA-" . bin2hex(random_bytes(16));
    sql(
        "INSERT INTO payments(tenant_id,owner_id,purpose,resource_id,plan_id,payer_user_id,amount,currency,reference,request_key,plan_snapshot) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)",
        [
            tid(),
            $own,
            $purpose,
            $resource["id"] ?? null,
            $plan["id"] ?? null,
            user()["id"],
            $amount,
            $currency,
            $ref,
            $key,
            $snapshot,
        ],
    );
    $id = (int) db()->lastInsertId();
    $saved=get_payment($id);
    if($saved["purpose"]!==$purpose||($purpose==="subscription"&&((int)$saved["plan_id"]!==(int)$plan["id"]||(int)(json_decode($saved["plan_snapshot"]??"{}",true)["months"]??0)!==$months))||($purpose==="fee"&&(int)$saved["resource_id"]!==(int)$resource["id"]))fail("Identificador reutilizado en otra operación.",409);
    if($saved["reference"]===$ref)audit("payment.created", ["id" => $id, "purpose" => $purpose]);
    reply($saved);
}
if ($action === "payment_options") {
    $p = get_payment((int) ($_GET["id"] ?? 0));
    $banks = sql(
        "SELECT id,bank,holder,cbu,alias,logo_file_id FROM bank_accounts WHERE owner_id=? AND active=1",
        [$p["owner_id"]],
    )->fetchAll();
    if ($p["purpose"]==="subscription") {
        $mp=sql("SELECT enabled FROM snb_mp_credentials WHERE owner_id=0 AND environment='production' AND validated_at IS NOT NULL",[])->fetchColumn();
        $test=user()["superadmin"]&&sql("SELECT enabled FROM snb_mp_credentials WHERE owner_id=0 AND environment='test' AND validated_at IS NOT NULL",[])->fetchColumn();
        $contract=sql("SELECT id,status,environment,payment_status FROM snb_mp_contracts WHERE payment_id=?",[$p["id"]])->fetch()?:null;
        reply(["banks"=>$banks,"mercadopago"=>(bool)$mp&&$p["currency"]==="ARS","mp_test"=>(bool)$test&&$p["currency"]==="ARS","recurring"=>true,"contract"=>$contract]);
    }
    $mp = sql("SELECT mp_enabled FROM payment_settings WHERE owner_id=?", [$p["owner_id"]])->fetchColumn();
    reply(["banks" => $banks, "mercadopago" => (bool) $mp,"recurring"=>false]);
}
if ($action === "transfer" && $method === "POST") {
    $b = input();
    $p = get_payment((int) ($b["id"] ?? 0));
    if($p["purpose"]==="subscription")permit(["admin","accountant"]);
    if (!in_array($p["status"], ["pending", "rejected"], true)) {
        fail("Esta operación ya está en revisión o pagada.");
    }
    if($p["purpose"]==="subscription" && sql("SELECT 1 FROM snb_mp_contracts WHERE active_tenant=? OR payment_id=?",[$p["tenant_id"],$p["id"]])->fetchColumn())fail("Existe una suscripción de débito abierta. Cancelala antes de transferir.",409);
    $bank = sql(
        "SELECT id FROM bank_accounts WHERE id=? AND owner_id=? AND active=1",
        [(int) ($b["bank_id"] ?? 0), $p["owner_id"]],
    )->fetchColumn();
    $file = sql(
        "SELECT id FROM files WHERE id=? AND tenant_id=? AND user_id=? AND purpose='proof'",
        [(int) ($b["file_id"] ?? 0), tid(), user()["id"]],
    )->fetchColumn();
    if (!$bank || !$file) {
        fail("Seleccioná cuenta y comprobante.");
    }
    $changed=mp_with_lock("tenant:".$p["tenant_id"],function()use($p,$bank,$file){
        if($p["purpose"]==="subscription" && sql("SELECT 1 FROM snb_mp_contracts WHERE active_tenant=? OR payment_id=?",[$p["tenant_id"],$p["id"]])->fetchColumn())fail("Existe un contrato de débito abierto.",409);
        return sql("UPDATE payments SET status='review',method='transfer',bank_id=?,proof_file_id=? WHERE id=? AND status IN ('pending','rejected') AND checkout_url IS NULL AND mp_order_id IS NULL",[$bank,$file,$p["id"]])->rowCount();
    });
    if(!$changed)fail("La operación ya tiene una orden de Mercado Pago o está en revisión.",409);
    audit("payment.transfer_submitted", ["id" => $p["id"]]);
    reply(["ok" => true]);
}
if ($action === "review_payment" && $method === "POST") {
    $b = input();
    $p = sql("SELECT * FROM payments WHERE id=?", [
        (int) ($b["id"] ?? 0),
    ])->fetch();
    if (!$p) {
        fail("Pago no encontrado.");
    }
    if ((int) $p["owner_id"] === 0) {
        super();
    } else {
        if ((int) $p["owner_id"] !== tid() || (int)$p["tenant_id"]!==tid()) {
            fail("Sin acceso.", 403);
        }
        permit(["admin", "accountant"]);
    }
    if ($p["method"] !== "transfer" || $p["status"] !== "review") {
        fail("Solo se revisan transferencias pendientes.");
    }
    $note = trim($b["note"] ?? "");
    if ($note === "") {
        fail("Indicá el resultado de la revisión.");
    }
    if (($b["decision"] ?? "") === "approve") {
        settle_payment((int) $p["id"], "transfer");
    } elseif (($b["decision"] ?? "") === "reject") {
        if(!sql("UPDATE payments SET status='rejected' WHERE id=? AND status='review'",[$p["id"]])->rowCount())fail("La operación ya fue revisada.",409);
    } else {
        fail("Decisión inválida.");
    }
    sql("UPDATE payments SET reviewed_by=?,review_note=? WHERE id=?", [
        user()["id"],
        $note,
        $p["id"],
    ]);
    audit("payment.reviewed", ["id" => $p["id"], "decision" => $b["decision"]]);
    reply(["ok" => true]);
}
if ($action === "checkout" && $method === "POST") {
    $b=input();$p=get_payment((int)($b["id"]??0));
    if ($p["purpose"]==="subscription") {
        permit(["admin","accountant"]);
        if(!empty($p["mp_order_id"])){
            if (!empty($p["checkout_url"])&&mp_checkout_url_valid($p["checkout_url"]))reply(["url"=>$p["checkout_url"],"legacy"=>true]);
            fail("Existe una orden anterior; consultá su estado o solicitá revisión.",409);
        }
        if(!in_array(($b["environment"]??"production"),["production","test"],true))fail("Entorno inválido.",422);
        if(($b["recurring_consent"]??false)!==true)fail("Confirmá que querés autorizar débitos recurrentes.",422);
        if(!empty(setting("demo:".(int)$p["tenant_id"])["created"]))fail("La institución DEMO no admite cobros.",403);
        try {reply(mp_contract_checkout($p,(string)($b["environment"]??"production"),true,(string)($b["test_email"]??"")));}
        catch(Throwable $e){fail(mp_api_message($e),((int)$e->getCode()===403?422:409));}
    }
    if(!in_array($p["status"],["pending","rejected"],true))fail("La operación ya está pagada o en revisión.");
    if((int)$p["payer_user_id"]!==(int)user()["id"])fail("Solo el titular puede iniciar el pago.",403);
    $GLOBALS["safe_error"]="No se pudo abrir Mercado Pago. Verificá la configuración o intentá más tarde.";
    $s=sql("SELECT * FROM payment_settings WHERE owner_id=?",[$p["owner_id"]])->fetch();
    if(!$s||!$s["mp_enabled"])fail("Mercado Pago no está habilitado.");
    $token=unseal($s["mp_token"]);
    if(!str_starts_with($token,"APP_USR-"))fail("Se requieren credenciales de producción de Mercado Pago.");
    $email=sql("SELECT email FROM users WHERE id=?",[$p["payer_user_id"]])->fetchColumn();
    $return=public_base()."index.php?payment=".$p["id"];
    db()->beginTransaction();
    try {
        $p=sql("SELECT * FROM payments WHERE id=? FOR UPDATE",[$p["id"]])->fetch();
        if(!in_array($p["status"],["pending","rejected"],true)){db()->rollBack();fail("La operación ya está pagada o en revisión.",409);}
        if(!empty($p["checkout_url"])){
            $checkout=$p["checkout_url"];
            if(!mp_checkout_url_valid($checkout))throw new RuntimeException("URL de Mercado Pago inválida.");
            db()->commit();reply(["url"=>$checkout,"order_id"=>$p["mp_order_id"]]);
        }
        $result=api_mp("POST","/v1/orders",$token,mp_order_payload($p,(string)$email,$return),$p["reference"]);
        $id=(string)($result["id"]??"");$checkout=(string)($result["checkout_url"]??"");
        if(!mp_order_matches($p,$result,$id)||!mp_checkout_url_valid($checkout))throw new RuntimeException("Mercado Pago retornó una orden inválida.");
        sql("UPDATE payments SET mp_order_id=?,checkout_url=?,method='mercadopago' WHERE id=?",[$id,$checkout,$p["id"]]);
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    reply(["url"=>$checkout,"order_id"=>$id]);
}
if ($action === "verify_payment" && $method === "POST") {
    $b=input();$p=get_payment((int)($b["id"]??0));
    if($p["purpose"]==="subscription")permit(["admin","accountant"]);
    $GLOBALS["safe_error"]="No se pudo verificar la operación en Mercado Pago.";
    $contract=sql("SELECT * FROM snb_mp_contracts WHERE payment_id=? AND tenant_id=?",[$p["id"],$p["tenant_id"]])->fetch();
    if($contract){
        try{reply(mp_sync_contract($contract));}
        catch(Throwable $e){fail(mp_api_message($e),502);}
    }
    if(!empty($p["mp_order_id"])){
        $id=trim((string)($b["mp_order_id"]??""));
        if($id!==""&&$id!==$p["mp_order_id"])fail("La orden no coincide con esta operación.");
        reply(reconcile_mp_order($p,$p["mp_order_id"]));
    }
    // Compatibilidad de consulta para operaciones anteriores; no se crean Preferences.
    if(empty($p["checkout_url"])&&empty($p["mp_payment_id"]))fail("Todavía no existe una orden de Mercado Pago.");
    reply(reconcile_mp($p,(string)($b["mp_payment_id"]??$p["mp_payment_id"]??"")));
}


if ($action === 'billing_cycle' && $method === 'POST') {
    super();
    $b=input();
    $plan=(int)($b['plan_id']??0);$months=(int)($b['months']??0);
    $price=mp_decimal_cents($b['price']??null);$discount=mp_decimal_cents($b['discount']??0);
    $currency=(string)($b['currency']??'ARS');$enabled=!empty($b['enabled']);
    if(!isset(mp_cycle_names()[$months])||!sql('SELECT id FROM plans WHERE id=?',[$plan])->fetchColumn()||$price===null||$price<0||$discount===null||$discount>=10000||!in_array($currency,['ARS','USD','EUR','BRL','CLP','COP','MXN','UYU','PEN'],true)||($enabled&&$price<=0))fail('Revisá período, precio, moneda y descuento.',422);
    $values=['price'=>mp_fmt_cents($price),'discount'=>mp_fmt_cents($discount)];
    if($enabled&&(float)mp_discounted_amount($values)<=0)fail('El precio final debe ser mayor a cero.',422);
    sql('INSERT INTO snb_billing_cycles(plan_id,months,price,currency,discount,enabled) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE price=VALUES(price),currency=VALUES(currency),discount=VALUES(discount),enabled=VALUES(enabled)',[$plan,$months,$values['price'],$currency,$values['discount'],$enabled?1:0]);
    sql("UPDATE snb_mp_plan_links SET status=CASE WHEN remote_id IS NULL THEN status ELSE 'dirty' END WHERE plan_id=? AND months=?",[$plan,$months]);
    audit('subscription.cycle_saved',['plan_id'=>$plan,'months'=>$months],0);
    reply(['ok'=>true,'final_price'=>$price>0?mp_discounted_amount($values):'0.00']);
}
if ($action === 'mp_plan_sync' && $method === 'POST') {
    super();$b=input();
    if(($b['confirmed']??false)!==true)fail('Confirmá la sincronización del plan.',422);
    $months=(int)($b['months']??0);$env=(string)($b['environment']??'production');
    if(!isset(mp_cycle_names()[$months])||!in_array($env,['production','test'],true))fail('Ciclo o entorno inválido.',422);
    try{reply(mp_plan_link_sync((int)($b['plan_id']??0),$months,$env));}
    catch(Throwable $e){fail(mp_api_message($e),422);}
}
if ($action === 'subscription_overview' && $method === 'GET') {
    $platform=($_GET['scope']??'')==='platform';$params=[];
    if($platform)super();else{permit(['admin','accountant']);$params[]=tid();}
    $env=($platform&&($_GET['environment']??'')==='test')?'test':'production';
    $q="SELECT t.id AS tenant_id,t.name AS tenant_name,t.active AS tenant_active,s.plan_id,s.starts_on,s.ends_on,s.status AS access_status,p.name AS plan_name,c.id AS contract_id,c.status AS contract_status,c.payment_status,c.months,c.amount,c.currency,c.last_paid_at,c.next_debit_at,c.environment,cp.name AS contract_plan
        FROM tenants t LEFT JOIN subscriptions s ON s.tenant_id=t.id LEFT JOIN plans p ON p.id=s.plan_id
        LEFT JOIN snb_mp_contracts c ON c.id=(SELECT MAX(x.id) FROM snb_mp_contracts x WHERE x.tenant_id=t.id AND x.environment=?)
        LEFT JOIN plans cp ON cp.id=c.plan_id";
    $rows=sql($q.($platform?"":" WHERE t.id=?").' ORDER BY t.name',[$env,...$params])->fetchAll();
    foreach($rows as &$r){
        $r['display_status']=!$r['tenant_active']?'suspended':($r['contract_status']==='cancelled'?'cancelled':($r['contract_status']==='paused'||$r['access_status']==='suspended'?'suspended':($r['access_status']==='active'&&$r['ends_on']>=date('Y-m-d')&&$r['starts_on']<=date('Y-m-d')?'active':($r['ends_on']&&$r['ends_on']<date('Y-m-d')?'expired':'pending'))));
    }unset($r);
    reply($rows);
}
if ($action === 'subscription_history' && $method === 'GET') {
    $platform=($_GET['scope']??'')==='platform';
    $tenant=(int)($_GET['tenant_id']??0);
    if($platform)super();else{permit(['admin','accountant']);if($tenant!==tid())fail('Institución no encontrada.',404);}
    if(!sql('SELECT id FROM tenants WHERE id=?',[$tenant])->fetchColumn())fail('Institución no encontrada.',404);
    $payments=sql("SELECT id,amount,currency,status,method,created_at,paid_at,plan_snapshot FROM payments WHERE tenant_id=? AND owner_id=0 AND purpose='subscription'".($platform?"":" AND (method IS NULL OR method<>'mp_test') AND NOT EXISTS(SELECT 1 FROM snb_mp_contracts c WHERE c.payment_id=payments.id AND c.environment='test')")." ORDER BY id DESC LIMIT 250",[$tenant])->fetchAll();
    $charges=sql("SELECT c.id AS contract_id,c.status AS contract_status,c.environment,c.months,i.invoice_id,i.amount,i.currency,i.debit_date,i.invoice_status,i.payment_status,i.coverage_end FROM snb_mp_charges i JOIN snb_mp_contracts c ON c.id=i.contract_id WHERE c.tenant_id=?".($platform?"":" AND c.environment='production'")." ORDER BY i.id DESC LIMIT 250",[$tenant])->fetchAll();
    reply(['payments'=>$payments,'charges'=>$charges]);
}
if ($action === 'mp_subscription_action' && $method === 'POST') {
    $platform=($_GET['scope']??'')==='platform';
    if($platform)super();else permit(['admin','accountant']);
    $b=input();$id=(int)($b['id']??0);$act=(string)($b['operation']??'');
    $c=$platform?sql('SELECT * FROM snb_mp_contracts WHERE id=?',[$id])->fetch():sql("SELECT * FROM snb_mp_contracts WHERE id=? AND tenant_id=? AND environment='production'",[$id,tid()])->fetch();
    if(!$c)fail('Suscripción no encontrada.',404);
    if(!in_array($act,['sync','pause','resume','cancel'],true)||($act!=='sync'&&($b['confirmed']??false)!==true))fail('Acción no confirmada.',422);
    if(empty($c['remote_id'])){
        if($act==='cancel'&&empty($c['creation_attempted_at'])){
            sql("UPDATE snb_mp_contracts SET status='cancelled',active_tenant=NULL WHERE id=? AND remote_id IS NULL AND creation_attempted_at IS NULL",[$id]);
            audit('subscription.cancelled_local',['contract_id'=>$id],(int)$c['tenant_id']);
            reply(['ok'=>true,'status'=>'cancelled']);
        }
        fail('La creación todavía no se confirmó. Consultá el intento desde la operación original; no se duplicará.',409);
    }
    try{reply(mp_contract_management($c,$act));}
    catch(Throwable $e){fail(mp_api_message($e),422);}
}
