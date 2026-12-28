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
        if (!empty($_SESSION["tenant_id"])) {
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
        "version" => "0.1.2-pilot",
    ]);
}
if ($action === "login" && $method === "POST") {
    $b = input();
    $email = strtolower(trim((string) ($b["email"] ?? "")));
    $ip = $_SERVER["REMOTE_ADDR"] ?? "";
    $bucket = hash("sha256", $ip);
    $limit = sql("SELECT * FROM login_attempts WHERE bucket=?", [
        $bucket,
    ])->fetch();
    if (
        $limit &&
        (int) $limit["attempts"] >= 10 &&
        strtotime($limit["last_at"]) > time() - 900
    ) {
        fail("Demasiados intentos. Esperá 15 minutos.", 429);
    }
    $u = sql("SELECT * FROM users WHERE email=?", [$email])->fetch();
    if (
        !$u ||
        !password_verify(
            (string) ($b["password"] ?? ""),
            $u["password_hash"],
        ) ||
        !$u["active"]
    ) {
        sql(
            "INSERT INTO login_attempts(bucket,attempts,last_at) VALUES(?,1,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(last_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE),1,attempts+1),last_at=NOW()",
            [$bucket],
        );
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
    ];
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
    // El webhook no confía en el cuerpo ni en el estado recibido: firma + consulta autenticada a MP.
    $own = (int) ($_GET["owner"] ?? -1);
    $s = sql("SELECT * FROM payment_settings WHERE owner_id=?", [
        $own,
    ])->fetch();
    if (!$s || !$s["mp_enabled"]) {
        fail("No disponible.", 404);
    }
    $raw = file_get_contents("php://input");
    $b = json_decode($raw, true) ?? [];
    $id =
        (string) ($_GET["data_id"] ??
            ($_GET["data.id"] ?? ($b["data"]["id"] ?? "")));
    $sig = $_SERVER["HTTP_X_SIGNATURE"] ?? "";
    $parts = [];
    foreach (explode(",", $sig) as $part) {
        $kv = explode("=", trim($part), 2);
        if (count($kv) === 2) {
            $parts[$kv[0]] = $kv[1];
        }
    }
    $ts = $parts["ts"] ?? "";
    $requestId = $_SERVER["HTTP_X_REQUEST_ID"] ?? "";
    $secret = unseal($s["mp_webhook_secret"]);
    if (
        !$secret ||
        !ctype_digit($ts) ||
        !$requestId ||
        !preg_match('/^\d{1,30}$/', $id)
    ) {
        fail("Firma incompleta.", 401);
    }
    $timestamp = (int) $ts;
    if ($timestamp > 100000000000) {
        $timestamp = (int) ($timestamp / 1000);
    }
    if (abs(time() - $timestamp) > 600) {
        fail("Notificación vencida.", 401);
    }
    $manifest =
        "id:" .
        strtolower($id) .
        ";request-id:" .
        $requestId .
        ";ts:" .
        $ts .
        ";";
    $expected = hash_hmac("sha256", $manifest, $secret);
    if (!hash_equals($expected, $parts["v1"] ?? "")) {
        fail("Firma inválida.", 401);
    }
    $pay = api_mp("GET", "/v1/payments/" . $id, unseal($s["mp_token"]));
    $p = sql("SELECT * FROM payments WHERE reference=? AND owner_id=?", [
        $pay["external_reference"] ?? "",
        $own,
    ])->fetch();
    if (!$p) {
        reply(["ignored" => true]);
    }
    reconcile_mp($p, $id);
    reply(["ok" => true]);
}
user();
if (
    $action !== "select_tenant" &&
    !empty($_SERVER["HTTP_X_TENANT_ID"]) &&
    (int) $_SERVER["HTTP_X_TENANT_ID"] !== (int) ($_SESSION["tenant_id"] ?? 0)
) {
    fail(
        "La institución activa cambió en otra pestaña. Recargá antes de continuar.",
        409,
    );
}
if ($action === "logout" && $method === "POST") {
    audit("auth.logout");
    $_SESSION = [];
    session_destroy();
    reply(["ok" => true]);
}
if ($action === "password" && $method === "POST") {
    $b = input();
    $h = sql("SELECT password_hash FROM users WHERE id=?", [
        user()["id"],
    ])->fetchColumn();
    if (!password_verify($b["current"] ?? "", $h)) {
        fail("Contraseña actual incorrecta.");
    }
    if (strlen($b["password"] ?? "") < 12) {
        fail("Usá al menos 12 caracteres.");
    }
    sql("UPDATE users SET password_hash=? WHERE id=?", [
        password_hash($b["password"], PASSWORD_DEFAULT),
        user()["id"],
    ]);
    session_regenerate_id(true);
    audit("auth.password");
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
