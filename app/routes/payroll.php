<?php
// Controlador payroll; incluido únicamente por public/api.php.
if ($action === "payslip_response" && $method === "POST") {
    if(!module_permission("payslip","read"))fail("Sin permiso para consultar recibos.",403);
    $b = input();
    db()->beginTransaction();
    try {
        $row = sql(
            "SELECT * FROM resources WHERE tenant_id=? AND id=? AND kind='payslip' FOR UPDATE",
            [tid(), (int) ($b["id"] ?? 0)],
        )->fetch();
        if (!$row) {
            throw new RuntimeException("Recibo no encontrado.");
        }
        $d = json_decode($row["data"], true);
        $response = $b["response"] ?? "";
        $reason = trim($b["reason"] ?? "");
        if ((int) $d["user_id"] === (int) user()["id"]) {
            if (
                empty($d["published"]) ||
                !in_array(
                    $response,
                    ["Aceptado", "Revisión solicitada"],
                    true,
                ) ||
                ($response === "Revisión solicitada" && $reason === "")
            ) {
                throw new RuntimeException(
                    "Seleccioná una acción e indicá el motivo de revisión.",
                );
            }
        } else {
            permit(["admin", "hr", "accountant"]);
            if(!module_permission("payslip","write")){db()->rollBack();fail("Sin permiso para administrar recibos.",403);}
            if (
                !in_array($response, ["En revisión", "Resuelto"], true) ||
                $reason === ""
            ) {
                throw new RuntimeException(
                    "La respuesta administrativa requiere una observación.",
                );
            }
        }
        if (strlen($reason) > 10000) {
            throw new RuntimeException("Observación demasiado larga.");
        }
        $proof = (int) ($b["file_id"] ?? 0);
        if (
            $proof &&
            !sql(
                "SELECT id FROM files WHERE id=? AND tenant_id=? AND user_id=? AND purpose='review'",
                [$proof, tid(), user()["id"]],
            )->fetch()
        ) {
            throw new RuntimeException("Adjunto inválido.");
        }
        $d["response"] = $response;
        $d["history"][] = [
            "user_id" => user()["id"],
            "name" => user()["name"],
            "at" => date(DATE_ATOM),
            "response" => $response,
            "reason" => $reason,
            "file_id" => $proof ?: null,
        ];
        sql(
            "UPDATE resources SET data=?,rev=rev+1 WHERE tenant_id=? AND id=?",
            [json($d), tid(), $row["id"]],
        );
        notify_users(
            (int) $d["user_id"] === (int) user()["id"]
                ? payroll_admins()
                : [(int) $d["user_id"]],
            "Actualización de recibo #" . $row["id"],
            $response . ": " . $reason,
        );
        audit("payslip.response", [
            "id" => $row["id"],
            "response" => $response,
        ]);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        if(get_class($e)===RuntimeException::class)fail($e->getMessage());
        throw $e;
    }
    reply(["ok" => true]);
}
if ($action === "payslip_replace" && $method === "POST") {
    writable();
    permit(["admin", "hr", "accountant"]);
    if(!module_permission("payslip","write"))fail("Sin permiso para administrar recibos.",403);
    $b = input();
    $r = resource((int) ($b["id"] ?? 0), "payslip");
    $d = validate("payslip", $b["data"] ?? []);
    if ((int) $d["user_id"] !== (int) $r["data"]["user_id"]) {
        fail("La nueva versión debe corresponder al mismo empleado.");
    }
    $d["version"] = (int) ($r["data"]["version"] ?? 1) + 1;
    $d["replaces"] = $r["id"];
    $d["response"] = "Pendiente de respuesta";
    $d["history"] = [];
    sql(
        "INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,'payslip',?,?)",
        [tid(), json($d), user()["id"]],
    );
    $id = (int) db()->lastInsertId();
    if (!empty($d["published"])) {
        notify_users(
            [(int) $d["user_id"]],
            "Recibo corregido disponible",
            "Se publicó la versión " .
                $d["version"] .
                " del recibo " .
                $d["period"] .
                ". Revisalo desde Mis recibos.",
        );
    }
    audit("payslip.replaced", ["old" => $r["id"], "new" => $id]);
    reply(["id" => $id]);
}
if ($action === "mark_read" && $method === "POST") {
    $r = resource((int) (input()["id"] ?? 0), "notice");
    if (!can_read($r)) {
        fail("Sin acceso.", 403);
    }
    sql(
        "UPDATE resources SET data=JSON_SET(data,?,?),rev=rev+1 WHERE tenant_id=? AND id=?",
        ['$.read_by.u' . user()["id"], date(DATE_ATOM), tid(), $r["id"]],
    );
    reply(["ok" => true]);
}
if ($action === "audit") {
    permit(["admin", "director"]);
    $limit = min(500, max(1, (int) ($_GET["limit"] ?? 100)));
    $offset = max(0, (int) ($_GET["offset"] ?? 0));
    reply(
        sql(
            "SELECT a.*,u.name FROM audit a JOIN users u ON u.id=a.user_id WHERE a.tenant_id=? ORDER BY a.id DESC LIMIT " .
                $limit .
                " OFFSET " .
                $offset,
            [tid()],
        )->fetchAll(),
    );
}
