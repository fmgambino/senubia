<?php
// Controlador auth; incluido únicamente por public/api.php.
if ($action === "portal" && $method === "GET") {
    $slug = trim((string) ($_GET["slug"] ?? ""));
    if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/', $slug)) {
        fail("Código institucional inválido.");
    }
    $portal = sql(
        "SELECT id,name,slug FROM tenants WHERE slug=? AND active=1",
        [$slug],
    )->fetch();
    if (!$portal) {
        fail("Institución no encontrada.", 404);
    }
    $portal["settings"]=public_settings((int)$portal["id"]);
    reply($portal);
}
if ($action === "session") {
    $_SESSION["csrf"] ??= bin2hex(random_bytes(32));
    $u = null;
    $tenants = [];
    $r = [];
    if (!empty($_SESSION["uid"])) {
        $u = user();
        $tenants = $u["superadmin"]
            ? sql(
                "SELECT id,name,slug,active FROM tenants ORDER BY name",
            )->fetchAll()
            : sql(
                "SELECT t.id,t.name,t.slug,t.active FROM tenants t JOIN memberships m ON m.tenant_id=t.id WHERE m.user_id=?",
                [user()["id"]],
            )->fetchAll();
        if (!empty($_SESSION["tenant_id"])&&!membership_pending((int)$_SESSION["tenant_id"],(int)$u["id"])) {
            $r = roles();
        }
    }
    reply([
        "user" => $u,
        "csrf" => $_SESSION["csrf"],
        "tenants" => $tenants,
        "tenant_id" => $_SESSION["tenant_id"] ?? null,
        "roles" => $r,
        "role_names" => ROLES,
        "modules" => modules(),
        "platform_url" => config()["base_url"],
        "version" => app_version(),
        "settings" => public_settings((int)($_SESSION["tenant_id"]??0)),
        "pending" => $u&&!empty($_SESSION["tenant_id"])?membership_pending((int)$_SESSION["tenant_id"],(int)$u["id"]):false,
        "profile" => $u?setting('user:'.$u['id']):null,
        "oauth_message" => $_SESSION['oauth_message']??'',
        "google_enabled" => !empty(integration_settings()['google_client_id'])&&!empty(integration_settings()['google_client_secret']),
        "permissions" => $u&&!empty($r)&&!empty($_SESSION['tenant_id'])?setting('permissions:'.$_SESSION['tenant_id']):[],
    ]);
}
if ($action === "login" && $method === "POST") {
    $b = input();
    $email = is_string($b["email"]??null) ? strtolower(trim($b["email"])) : "";
    $ip = $_SERVER["REMOTE_ADDR"] ?? "";
    $bucket = hash("sha256", $ip);
    auth_reserve_attempt($bucket, 10);
    $password = $b["password"] ?? "";
    if (!is_string($password) || strlen($password)>4096 || !is_string($b["email"]??null) || strlen($email)>190) {
        fail("Correo o contraseña incorrectos.", 401);
    }
    $u = sql("SELECT * FROM users WHERE email=?", [$email])->fetch();
    if (
        !$u ||
        !password_verify(
            $password,
            $u["password_hash"],
        ) ||
        !$u["active"]
    ) {
        fail("Correo o contraseña incorrectos.", 401);
    }

    $selected = null;
    $portalSlug = $HOST_PORTAL ?: trim((string) ($b["portal"] ?? ""));
    if ($portalSlug !== "") {
        $portal = sql("SELECT id FROM tenants WHERE slug=? AND active=1", [
            $portalSlug,
        ])->fetch();
        if (
            !$portal ||
            (!$u["superadmin"] &&
                !sql(
                    "SELECT 1 FROM memberships WHERE tenant_id=? AND user_id=?",
                    [$portal["id"], $u["id"]],
                )->fetch())
        ) {
            fail("Tu cuenta no tiene acceso a esta institución.", 403);
        }
        $selected = (int) $portal["id"];
    }
    sql("DELETE FROM login_attempts WHERE bucket=?", [$bucket]);
    session_regenerate_id(true);
    $_SESSION = [
        "uid" => (int) $u["id"],
        "csrf" => bin2hex(random_bytes(32)),
        "last_seen" => time(),
        "issued_at" => time(),
        "auth_epoch" => setting("session-revoked:".$u["id"])["epoch"]??"",
        "session_seconds" => !empty($b["trusted"])?28800:7200,
    ];
    if(!empty($b['trusted'])){ $params=session_get_cookie_params();setcookie(session_name(),session_id(),['expires'=>time()+28800,'path'=>$params['path'],'secure'=>$params['secure'],'httponly'=>true,'samesite'=>'Lax']);}
    $t = sql("SELECT tenant_id FROM memberships WHERE user_id=? LIMIT 1", [
        $u["id"],
    ])->fetchColumn();
    if ($selected) {
        $_SESSION["tenant_id"] = $selected;
    } elseif ($t) {
        $_SESSION["tenant_id"] = (int) $t;
    }
    audit("auth.login");
    reply(["ok" => true]);
}
if ($action === "webhook" && $method === "POST") {
    if (isset($_GET["mp_env"])) mp_sub_webhook_route((string)$_GET["mp_env"]);
    $ownerRaw=(string)($_GET["owner"]??"");
    if(!ctype_digit($ownerRaw))fail("No disponible.",404);
    $own=(int)$ownerRaw;
    $s=sql("SELECT * FROM payment_settings WHERE owner_id=?",[$own])->fetch();
    if(!$s||empty($s["mp_token"])||empty($s["mp_webhook_secret"]))fail("No disponible.",404);
    // PHP normaliza data.id a data_id; se firma el parámetro, no el cuerpo.
    $id=(string)($_GET["data_id"]??$_GET["data.id"]??"");
    if(!mp_webhook_signature_valid($id,(string)($_SERVER["HTTP_X_SIGNATURE"]??""),(string)($_SERVER["HTTP_X_REQUEST_ID"]??""),unseal($s["mp_webhook_secret"]),time()))fail("Firma inválida.",401);
    if(mp_order_id_valid($id)){
        $p=sql("SELECT * FROM payments WHERE mp_order_id=? AND owner_id=?",[$id,$own])->fetch();
        if(!$p)reply(["ignored"=>true]);
        reconcile_mp_order($p,$id);reply(["ok"=>true]);
    }
    // Solo pagos numéricos legacy ya iniciados.
    $pay=api_mp("GET","/v1/payments/".$id,unseal($s["mp_token"]));
    $p=sql("SELECT * FROM payments WHERE reference=? AND owner_id=? AND mp_order_id IS NULL AND checkout_url IS NOT NULL AND NOT EXISTS (SELECT 1 FROM snb_mp_contracts c WHERE c.payment_id=payments.id)",[$pay["external_reference"]??"",$own])->fetch();
    if(!$p)reply(["ignored"=>true]);
    reconcile_mp($p,$id);reply(["ok"=>true]);
}
user();
if ($action !== "select_tenant") assert_tenant_request();
if ($action === "logout" && $method === "POST") {
    audit("auth.logout");
    $_SESSION = [];
    $cookie=session_get_cookie_params();
    setcookie(session_name(),"",["expires"=>time()-3600,"path"=>$cookie["path"],
        "secure"=>$cookie["secure"],"httponly"=>true,"samesite"=>"Lax"]);
    session_destroy();
    reply(["ok" => true]);
}
if ($action === "password" && $method === "POST") {
    $b = input();
    if (!valid_new_password($b["password"] ?? null)) {
        fail("Usá entre 12 y 72 bytes de contraseña.");
    }
    $current = $b["current"] ?? null;
    if (!is_string($current) || strlen($current)>4096) fail("Contraseña actual incorrecta.");
    $id=(int)user()["id"];
    db()->beginTransaction();
    try {
        $h = sql("SELECT password_hash FROM users WHERE id=? FOR UPDATE",[$id])->fetchColumn();
        if (!$h || !password_verify($current,$h)) {
            db()->rollBack();
            fail("Contraseña actual incorrecta.");
        }
        sql("UPDATE users SET password_hash=? WHERE id=?", [
            password_hash($b["password"], PASSWORD_DEFAULT), $id
        ]);
        $epoch=bin2hex(random_bytes(16));
        audit("auth.password");
        put_setting("session-revoked:".$id,["at"=>time(),"epoch"=>$epoch]);
        db()->commit();
    } catch(Throwable $e) {
        if(db()->inTransaction())db()->rollBack();
        throw $e;
    }
    session_regenerate_id(true);
    $_SESSION["auth_epoch"]=$epoch;
    reply(["ok" => true]);
}
if ($action === "select_tenant" && $method === "POST") {
    $id = (int) (input()["id"] ?? 0);
    if (
        $HOST_PORTAL &&
        $id !==
            (int) sql("SELECT id FROM tenants WHERE slug=?", [
                $HOST_PORTAL,
            ])->fetchColumn()
    ) {
        fail(
            "Abrí el subdominio de la institución que querés administrar.",
            403,
        );
    }
    if (
        !user()["superadmin"] &&
        !sql("SELECT 1 FROM memberships WHERE user_id=? AND tenant_id=?", [
            user()["id"],
            $id,
        ])->fetch()
    ) {
        fail("Sin acceso.", 403);
    }
    if (
        !sql("SELECT id FROM tenants WHERE id=? AND active=1", [$id])->fetch()
    ) {
        fail("Institución no disponible.");
    }
    $_SESSION["tenant_id"] = $id;
    audit("tenant.selected");
    reply(["ok" => true]);
}
