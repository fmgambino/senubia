<?php
// Controlador billing; incluido únicamente por public/api.php.
if ($action === "payment_settings") {
    $own = owner();
    if ($method === "GET") {
        $s = sql(
            "SELECT mp_enabled,mp_token,mp_webhook_secret FROM payment_settings WHERE owner_id=?",
            [$own],
        )->fetch();
        reply([
            "enabled" => (bool) ($s["mp_enabled"] ?? false),
            "has_token" => !empty($s["mp_token"]),
            "has_secret" => !empty($s["mp_webhook_secret"]),
            "webhook" =>
                config()["base_url"] . "/api.php?action=webhook&owner=" . $own,
        ]);
    }
    $b = input();
    $old = sql("SELECT * FROM payment_settings WHERE owner_id=?", [
        $own,
    ])->fetch();
    $token = trim($b["token"] ?? "");
    $secret = trim($b["secret"] ?? "");
    $enabled = !empty($b["enabled"]) ? 1 : 0;
    if (
        strlen($token) > 1000 ||
        strlen($secret) > 1000 ||
        str_contains($token, "\n")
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
        reply($prior);
    }
    $plan = null;
    $resource = null;
    $snapshot = null;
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
        $amount = $plan["price"];
        $own = 0;
        $snapshot = json([
            "name" => $plan["name"],
            "months" => (int) $plan["months"],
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
        "INSERT INTO payments(tenant_id,owner_id,purpose,resource_id,plan_id,payer_user_id,amount,reference,request_key,plan_snapshot) VALUES(?,?,?,?,?,?,?,?,?,?)",
        [
            tid(),
            $own,
            $purpose,
            $resource["id"] ?? null,
            $plan["id"] ?? null,
            user()["id"],
            $amount,
            $ref,
            $key,
            $snapshot,
        ],
    );
    $id = (int) db()->lastInsertId();
    audit("payment.created", ["id" => $id, "purpose" => $purpose]);
    reply(get_payment($id));
}
if ($action === "payment_options") {
    $p = get_payment((int) ($_GET["id"] ?? 0));
    $banks = sql(
        "SELECT id,bank,holder,cbu,alias,logo_file_id FROM bank_accounts WHERE owner_id=? AND active=1",
        [$p["owner_id"]],
    )->fetchAll();
    $mp = sql("SELECT mp_enabled FROM payment_settings WHERE owner_id=?", [
        $p["owner_id"],
    ])->fetchColumn();
    reply(["banks" => $banks, "mercadopago" => (bool) $mp]);
}
if ($action === "transfer" && $method === "POST") {
    $b = input();
    $p = get_payment((int) ($b["id"] ?? 0));
    if (!in_array($p["status"], ["pending", "rejected"], true)) {
        fail("Esta operación ya está en revisión o pagada.");
    }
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
    sql(
        "UPDATE payments SET status='review',method='transfer',bank_id=?,proof_file_id=? WHERE id=? AND status IN ('pending','rejected')",
        [$bank, $file, $p["id"]],
    );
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
        if ((int) $p["owner_id"] !== tid()) {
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
        sql(
            "UPDATE payments SET status='rejected' WHERE id=? AND status='review'",
            [$p["id"]],
        );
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
    $p = get_payment((int) (input()["id"] ?? 0));
    if ($p["status"] === "paid") {
        fail("La operación ya está pagada.");
    }
    $s = sql("SELECT * FROM payment_settings WHERE owner_id=?", [
        $p["owner_id"],
    ])->fetch();
    if (!$s || !$s["mp_enabled"]) {
        fail("Mercado Pago no está habilitado.");
    }
    if ($p["checkout_url"]) {
        reply(["url" => $p["checkout_url"]]);
    }
    $GLOBALS["safe_error"] =
        "No se pudo abrir Mercado Pago. Revisá las credenciales y probá nuevamente.";
    $url = config()["base_url"];
    $return = $url . "/index.php?payment=" . $p["id"];
    $result = api_mp(
        "POST",
        "/checkout/preferences",
        unseal($s["mp_token"]),
        [
            "items" => [
                [
                    "id" => $p["reference"],
                    "title" =>
                        $p["purpose"] === "subscription"
                            ? "Suscripción SENUBIA"
                            : "Cuota institucional",
                    "quantity" => 1,
                    "currency_id" => "ARS",
                    "unit_price" => (float) $p["amount"],
                ],
            ],
            "external_reference" => $p["reference"],
            "notification_url" =>
                $url . "/api.php?action=webhook&owner=" . $p["owner_id"],
            "back_urls" => [
                "success" => $return,
                "pending" => $return,
                "failure" => $return,
            ],
            "auto_return" => "approved",
        ],
        $p["reference"],
    );
    $checkout = $result["init_point"] ?? "";
    if (
        !preg_match(
            "~^https://([a-z0-9-]+\.)*mercadopago\.(com|com\.ar)/~i",
            $checkout,
        )
    ) {
        fail("URL de Mercado Pago no válida.");
    }
    sql("UPDATE payments SET checkout_url=? WHERE id=?", [$checkout, $p["id"]]);
    reply(["url" => $checkout]);
}
if ($action === "verify_payment" && $method === "POST") {
    $b = input();
    $p = get_payment((int) ($b["id"] ?? 0));
    $GLOBALS["safe_error"] =
        "No se pudo confirmar el pago con Mercado Pago. Revisá el número y la cuenta de cobro.";
    reply(reconcile_mp($p, (string) ($b["mp_payment_id"] ?? "")));
}
