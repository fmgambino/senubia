<?php
// Controlador platform; incluido únicamente por public/api.php.
if ($action === "plans") {
    if ($method === "GET") {
        reply(
            user()["superadmin"]
                ? sql("SELECT * FROM plans ORDER BY id")->fetchAll()
                : sql(
                    "SELECT * FROM plans WHERE enabled=1 ORDER BY price",
                )->fetchAll(),
        );
    }
    super();
    $b = input();
    $name = trim($b["name"] ?? "");
    $max = $b["max_students"] ?? null;
    $max = $max === "" ? null : $max;
    $price = $b["price"] ?? 0;
    $months = (int) ($b["months"] ?? 1);
    $enabled = !empty($b["enabled"]) ? 1 : 0;
    if (
        !$name ||
        strlen($name) > 100 ||
        ($max !== null && (!ctype_digit((string) $max) || (int) $max < 1)) ||
        !is_numeric($price) ||
        $price < 0 ||
        $price > 9999999999 ||
        $months < 1 ||
        $months > 24 ||
        ($enabled && $price <= 0)
    ) {
        fail(
            "Revisá nombre, cupo, importe y período. Un plan publicado debe tener precio mayor a cero.",
        );
    }
    $id = (int) ($b["id"] ?? 0);
    if ($id) {
        if (!sql("SELECT id FROM plans WHERE id=?", [$id])->fetch()) {
            fail("Plan inexistente.");
        }
        if ($max !== null) {
            $tenants = sql(
                "SELECT tenant_id FROM subscriptions WHERE plan_id=?",
                [$id],
            )->fetchAll();
            foreach ($tenants as $t) {
                if (student_count((int) $t["tenant_id"]) > (int) $max) {
                    fail(
                        "Hay instituciones que superan ese cupo. Creá otro plan para reducir el límite.",
                    );
                }
            }
        }
        sql(
            "UPDATE plans SET name=?,max_students=?,price=?,months=?,enabled=? WHERE id=?",
            [$name, $max, $price, $months, $enabled, $id],
        );
    } else {
        sql(
            "INSERT INTO plans(name,max_students,price,months,enabled) VALUES(?,?,?,?,?)",
            [$name, $max, $price, $months, $enabled],
        );
        $id = (int) db()->lastInsertId();
    }
    audit("plan.saved", ["id" => $id], 0);
    reply(["id" => $id]);
}
if ($action === "tenants") {
    super();
    if ($method === "GET") {
        reply(
            sql(
                "SELECT t.*,c.cue,c.contact,c.evidence,s.plan_id,s.starts_on,s.ends_on,s.status,p.name AS plan_name,p.max_students FROM tenants t LEFT JOIN snb_cue_claims c ON c.tenant_id=t.id LEFT JOIN subscriptions s ON s.tenant_id=t.id LEFT JOIN plans p ON p.id=s.plan_id ORDER BY t.id DESC",
            )->fetchAll(),
        );
    }
    $b = input();
    $name = trim($b["name"] ?? "");
    $slug = strtolower(trim($b["slug"] ?? ""));
    if (
        !$name ||
        in_array(
            $slug,
            [
                "api",
                "file",
                "index",
                "install",
                "assets",
                "public",
                "storage",
                "app",
                "database",
                "docs",
                "tests",
            ],
            true,
        ) ||
        !preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/', $slug)
    ) {
        fail("Nombre y código válidos requeridos.");
    }
    $id = (int) ($b["id"] ?? 0);
    if ($id) {
        $claim=sql('SELECT * FROM snb_cue_claims WHERE tenant_id=?',[$id])->fetch();
        if($claim && !empty($b['active']) && empty($b['verified']))fail('Confirmá la representación institucional antes de activar.');
        db()->beginTransaction();try{
        sql("UPDATE tenants SET name=?,slug=?,active=? WHERE id=?", [
            $name,
            $slug,
            !empty($b["active"]) ? 1 : 0,
            $id,
        ]);
        if($claim && !empty($b['active']))sql('UPDATE users SET active=1 WHERE email=? AND id IN (SELECT user_id FROM memberships WHERE tenant_id=?)',[$claim['contact'],$id]);
        db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
    } else {
        fail('Las nuevas instituciones deben solicitar el alta mediante CUE.');
    }
    audit("tenant.saved", ["id" => $id], 0);
    reply(["id" => $id]);
}
if ($action === "assign_subscription" && $method === "POST") {
    super();
    $b = input();
    $t = (int) ($b["tenant_id"] ?? 0);
    if(!empty(setting("demo:".$t)["created"]))fail("La institución DEMO no admite suscripciones comerciales.");
    $p = sql("SELECT * FROM plans WHERE id=?", [
        (int) ($b["plan_id"] ?? 0),
    ])->fetch();
    if (!$p || !sql("SELECT id FROM tenants WHERE id=? AND active=1", [$t])->fetch()) {
        fail("Institución o plan inválido.");
    }
    foreach (["starts_on", "ends_on"] as $f) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $b[$f] ?? "")) {
            fail("Fechas inválidas.");
        }
    }
    if ($b["ends_on"] < $b["starts_on"]) {
        fail("Rango de fechas inválido.");
    }
    $status = $b["status"] ?? "active";
    if (!in_array($status, ["active", "suspended"], true)) {
        fail("Estado inválido.");
    }
    db()->beginTransaction();
    try {
        sql("SELECT id FROM tenants WHERE id=? FOR UPDATE", [$t]);
        if (
            $p["max_students"] !== null &&
            student_count($t) > (int) $p["max_students"]
        ) {
            throw new RuntimeException("El plan no cubre los alumnos activos.");
        }
        sql(
            "INSERT INTO subscriptions(tenant_id,plan_id,starts_on,ends_on,status) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),starts_on=VALUES(starts_on),ends_on=VALUES(ends_on),status=VALUES(status)",
            [$t, $p["id"], $b["starts_on"], $b["ends_on"], $status],
        );
        audit(
            "subscription.assigned",
            ["tenant_id" => $t, "plan_id" => $p["id"], "status" => $status],
            0,
        );
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        fail($e->getMessage());
    }
    reply(["ok" => true]);
}
