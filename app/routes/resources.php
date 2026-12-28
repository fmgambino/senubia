<?php
// Controlador resources; incluido únicamente por public/api.php.
if ($action === "dashboard") {
    $t = tid();
    $sub = sql(
        "SELECT s.*,p.name,p.max_students,p.price FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE tenant_id=?",
        [$t],
    )->fetch();
    $counts = [];
    foreach (modules() as $kind => $def) {
        $n = 0;
        foreach (
            sql("SELECT * FROM resources WHERE tenant_id=? AND kind=?", [
                $t,
                $kind,
            ])->fetchAll()
            as $row
        ) {
            $row["data"] = json_decode($row["data"], true);
            if (can_read($row)) {
                $n++;
            }
        }
        $counts[$kind] = $n;
    }
    $totals = has(["admin", "director", "accountant"])
        ? sql(
            "SELECT purpose,COUNT(*) AS count,COALESCE(SUM(amount),0) AS total FROM payments WHERE tenant_id=? AND status='paid' GROUP BY purpose",
            [$t],
        )->fetchAll()
        : [];
    reply([
        "counts" => $counts,
        "students_active" => has(["admin", "director", "secretary"])
            ? student_count($t)
            : null,
        "subscription" => has(["admin", "accountant", "director"])
            ? $sub
            : null,
        "writable" => active_subscription(),
        "totals" => $totals,
    ]);
}
if ($action === "list") {
    $k = $_GET["kind"] ?? "";
    if (!isset(modules()[$k])) {
        fail("Módulo inválido.");
    }
    $rows = sql(
        "SELECT * FROM resources WHERE tenant_id=? AND kind=? ORDER BY id DESC",
        [tid(), $k],
    )->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $r["data"] = json_decode($r["data"], true);
        if (can_read($r)) {
            $out[] = $r;
        }
    }
    reply($out);
}
if ($action === "save" && $method === "POST") {
    writable();
    $b = input();
    $k = $b["kind"] ?? "";
    if (!isset(modules()[$k])) {
        fail("Módulo inválido.");
    }
    $id = (int) ($b["id"] ?? 0);
    $old = $id ? resource($id, $k) : null;
    $d = validate($k, $b["data"] ?? []);
    allowed_write($k, $d, $old);
    if ($old && !can_read($old)) {
        fail("Sin acceso al registro.", 403);
    }
    if ($k === "punch" && $old) {
        foreach (["user_id", "date", "time", "event", "source"] as $f) {
            if (($d[$f] ?? "") !== ($old["data"][$f] ?? "")) {
                fail(
                    "La marcación original es inmutable. Registrá la corrección en observaciones.",
                );
            }
        }
    }
    if ($k === "payslip" && $old && !empty($old["data"]["published"])) {
        fail(
            "Un recibo publicado es inmutable. Publicá una nueva versión desde Reemplazar recibo.",
        );
    }
    if ($old) {
        foreach (
            [
                "response",
                "history",
                "version",
                "replaces",
                "read_by",
                "import_key",
                "clock_id",
                "recipient_ids",
            ]
            as $f
        ) {
            if (isset($old["data"][$f])) {
                $d[$f] = $old["data"][$f];
            }
        }
    }
    if (
        $k === "student" &&
        $d["document"] !== "" &&
        sql(
            "SELECT id FROM resources WHERE tenant_id=? AND kind='student' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.document'))=? AND id<>?",
            [tid(), $d["document"], $id],
        )->fetch()
    ) {
        fail("Ya existe un alumno con ese documento.");
    }
    if (
        $k === "staff" &&
        sql(
            "SELECT id FROM resources WHERE tenant_id=? AND kind='staff' AND (JSON_UNQUOTE(JSON_EXTRACT(data,'$.clock_code'))=? OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.user_id'))=?) AND id<>?",
            [tid(), $d["clock_code"], $d["user_id"], $id],
        )->fetch()
    ) {
        fail("El legajo o código del reloj ya está vinculado.");
    }
    if (
        $k === "fee" &&
        $old &&
        sql("SELECT id FROM payments WHERE tenant_id=? AND resource_id=?", [
            tid(),
            $id,
        ])->fetch()
    ) {
        fail("La cuota ya tiene operaciones de pago. No puede modificarse.");
    }
    if ($k === "payslip") {
        $d["response"] = "Pendiente de respuesta";
        $d["history"] = [];
        $d["version"] = 1;
    }
    db()->beginTransaction();
    try {
        sql("SELECT id FROM tenants WHERE id=? FOR UPDATE", [tid()]);
        if (
            $k === "student" &&
            sql(
                "SELECT id FROM resources WHERE tenant_id=? AND kind='student' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.document'))=? AND id<>?",
                [tid(), $d["document"], $id],
            )->fetch()
        ) {
            throw new RuntimeException(
                "Ya existe un alumno con ese documento.",
            );
        }
        if (
            $k === "student" &&
            !empty($d["active"]) &&
            (!$old || empty($old["data"]["active"]))
        ) {
            quota();
        }
        if ($id) {
            if ((int) ($b["rev"] ?? 0) !== (int) $old["rev"]) {
                throw new RuntimeException(
                    "El registro cambió. Recargá y revisá antes de guardar.",
                );
            }
            $count = sql(
                "UPDATE resources SET data=?,rev=rev+1 WHERE tenant_id=? AND id=? AND rev=?",
                [json($d), tid(), $id, $old["rev"]],
            )->rowCount();
            if (!$count) {
                throw new RuntimeException(
                    "Conflicto de edición. Recargá el registro.",
                );
            }
        } else {
            sql(
                "INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,?,?,?)",
                [tid(), $k, json($d), user()["id"]],
            );
            $id = (int) db()->lastInsertId();
        }
        if ($k === "payslip" && !empty($d["published"])) {
            notify_users(
                [(int) $d["user_id"]],
                "Nuevo recibo de sueldo disponible",
                "Tu recibo del período " .
                    $d["period"] .
                    " está disponible en Mis recibos para consultar, aceptar o solicitar revisión.",
            );
        }
        audit("resource.saved", ["kind" => $k, "id" => $id]);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        fail($e->getMessage(), 409);
    }
    reply(["id" => $id]);
}
if ($action === "delete" && $method === "POST") {
    writable();
    $b = input();
    $r = resource((int) ($b["id"] ?? 0));
    if(!isset(modules()[$r["kind"]]))fail("Este módulo no está disponible.",410);
    permit(["admin"]);
    if (
        in_array(
            $r["kind"],
            [
                "punch",
                "payslip",
                "fee",
                "student",
                "course",
                "task",
                "lesson",
                "staff",
            ],
            true,
        )
    ) {
        fail(
            "Este registro conserva historial y relaciones. Usá su estado o publicá una corrección.",
        );
    }
    // Impide romper referencias desde cualquier otro recurso.
    foreach (
        sql("SELECT kind,data FROM resources WHERE tenant_id=? AND id<>?", [
            tid(),
            $r["id"],
        ])->fetchAll()
        as $row
    ) {
        $d = json_decode($row["data"], true);
        foreach (modules()[$row["kind"]]["fields"] as $f => $spec) {
            $type = explode("|", $spec)[1] ?? "";
            if (
                $type === $r["kind"] &&
                (int) ($d[$f] ?? 0) === (int) $r["id"]
            ) {
                fail("El registro está vinculado a otros datos.");
            }
        }
    }
    sql("DELETE FROM resources WHERE tenant_id=? AND id=? AND rev=?", [
        tid(),
        $r["id"],
        (int) ($b["rev"] ?? 0),
    ]);
    audit("resource.deleted", ["id" => $r["id"], "kind" => $r["kind"]]);
    reply(["ok" => true]);
}
