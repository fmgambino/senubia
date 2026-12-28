<?php
// Controlador users; incluido únicamente por public/api.php.
if ($action === "users") {
    tid();
    if ($method === "GET") {
        if (has(["admin", "hr", "accountant", "secretary", "director"])) {
            $rows=sql("SELECT u.id,u.name,u.email,u.active,m.roles FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? ORDER BY u.name",[tid()])->fetchAll();foreach($rows as &$row)$row['membership_status']=setting('membership:'.tid().':'.$row['id'])['status']??'active';reply($rows);
        }
        reply(
            sql(
                "SELECT u.id,u.name FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND u.id=?",
                [tid(), user()["id"]],
            )->fetchAll(),
        );
    }
    permit(["admin"]);
    $b = input();
    $name = trim($b["name"] ?? "");
    $email = strtolower(trim($b["email"] ?? ""));
    $r = $b["roles"] ?? [];
    $password = $b["password"] ?? "";
    if (
        !$name ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !is_array($r) ||
        !$r ||
        array_diff($r, array_keys(ROLES))
    ) {
        fail("Revisá nombre, correo y roles.");
    }
    $id = (int) ($b["id"] ?? 0);
    if ($id) {
        $existing = sql(
            "SELECT u.id,u.superadmin FROM users u JOIN memberships m ON m.user_id=u.id WHERE m.tenant_id=? AND u.id=?",
            [tid(), $id],
        )->fetch();
        if (!$existing) {
            fail("Usuario no encontrado.");
        }
        if ($existing["superadmin"]) {
            fail("El SuperAdmin se administra desde su propia cuenta.");
        }
        if ($id === (int) user()["id"] && !in_array("admin", $r, true)) {
            fail("No podés quitarte tu propio acceso administrativo.");
        }
        sql("UPDATE memberships SET roles=? WHERE tenant_id=? AND user_id=?", [
            json($r),
            tid(),
            $id,
        ]);
        if ($password !== "") {
            if (strlen($password) < 12) {
                fail("La contraseña debe tener al menos 12 caracteres.");
            }
            $members = (int) sql(
                "SELECT COUNT(*) FROM memberships WHERE user_id=?",
                [$id],
            )->fetchColumn();
            if ($members > 1 && !user()["superadmin"]) {
                fail(
                    "La contraseña de una cuenta compartida debe cambiarla su titular.",
                );
            }
            sql("UPDATE users SET password_hash=? WHERE id=?", [
                password_hash($password, PASSWORD_DEFAULT),
                $id,
            ]);
        }
    } else {
        if (sql("SELECT id FROM users WHERE email=?", [$email])->fetch()) {
            fail(
                "Ese correo ya existe. El SuperAdmin puede vincular la cuenta existente desde el procedimiento documentado.",
            );
        }
        if (strlen($password) < 12) {
            fail("Usá una contraseña de al menos 12 caracteres.");
        }
        db()->beginTransaction();
        try {
            sql("INSERT INTO users(name,email,password_hash) VALUES(?,?,?)", [
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
            ]);
            $id = (int) db()->lastInsertId();
            sql(
                "INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)",
                [tid(), $id, json($r)],
            );
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }
    audit("user.saved", ["id" => $id, "roles" => $r]);
    reply(["id" => $id]);
}
if ($action === "link_user" && $method === "POST") {
    super();
    $b = input();
    $id = sql("SELECT id FROM users WHERE email=?", [
        strtolower(trim($b["email"] ?? "")),
    ])->fetchColumn();
    $r = $b["roles"] ?? [];
    if (!$id || !is_array($r) || !$r || array_diff($r, array_keys(ROLES))) {
        fail("Correo o roles inválidos.");
    }
    sql(
        "INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?) ON DUPLICATE KEY UPDATE roles=VALUES(roles)",
        [tid(), $id, json($r)],
    );
    audit("user.linked", ["id" => $id]);
    reply(["ok" => true]);
}
