<?php
// Importador genérico de exportaciones autorizadas. No extrae datos del proveedor.
if ($action === "migration_runs" && $method === "GET") {
    permit(["admin"]);
    reply(
        sql(
            "SELECT id,source,kind,report,created_at FROM migration_runs WHERE tenant_id=? ORDER BY id DESC LIMIT 100",
            [tid()],
        )->fetchAll(),
    );
}
if ($action === "migration" && $method === "POST") {
    permit(["admin"]);
    writable();
    $b = input();
    $source = trim((string) ($b["source"] ?? "GENUBE"));
    $kind = (string) ($b["kind"] ?? "");
    $preview = !empty($b["preview"]);
    if (
        !preg_match('/^[\pL\pN _.-]{1,80}$/u', $source) ||
        (!isset(modules()[$kind]) &&
            !in_array($kind, ["user", "archive"], true))
    ) {
        fail("Origen o destino inválido.");
    }
    $csv = $b["csv"] ?? "";
    $mapping = $b["mapping"] ?? [];
    $defaults = $b["defaults"] ?? [];
    $sep = $b["separator"] ?? ";";
    if (
        !is_string($csv) ||
        strlen($csv) > 2000000 ||
        !in_array($sep, [",", ";", "\t"], true) ||
        !is_array($mapping) ||
        !is_array($defaults)
    ) {
        fail("Formato de importación inválido.");
    }
    $f = fopen("php://temp", "r+");
    fwrite($f, preg_replace('/^\xEF\xBB\xBF/', "", $csv));
    rewind($f);
    $headers = fgetcsv($f, 0, $sep, '"', "");
    if (!$headers) {
        fail("Archivo vacío.");
    }
    $headers = array_map("trim", $headers);
    if (count(array_unique($headers)) !== count($headers)) {
        fail("Hay encabezados repetidos.");
    }
    if (
        empty($mapping["external_id"]) ||
        !in_array($mapping["external_id"], $headers, true)
    ) {
        fail("Mapeá la columna de identificador original.");
    }
    $lines = [];
    while (($row = fgetcsv($f, 0, $sep, '"', "")) !== false) {
        if ($row === [null]) {
            continue;
        }
        if (count($lines) >= 500) {
            fail("Máximo 500 filas por lote.");
        }
        if (count($row) !== count($headers)) {
            fail(
                "La fila " .
                    (count($lines) + 2) .
                    " tiene una cantidad de columnas diferente al encabezado.",
            );
        }
        $lines[] = array_combine($headers, $row);
    }
    fclose($f);
    $report = [
        "preview" => $preview,
        "committed" => false,
        "total" => count($lines),
        "new" => 0,
        "duplicates" => 0,
        "archived" => 0,
        "errors" => [],
        "sample" => [],
    ];
    $credentials = [];
    $seen = [];
    db()->beginTransaction();
    $GLOBALS["migration_validation"] = true;
    try {
        sql("SELECT id FROM tenants WHERE id=? FOR UPDATE", [tid()]);
        sql(
            "INSERT INTO migration_runs(tenant_id,source,kind,user_id,report) VALUES(?,?,?,?,?)",
            [tid(), $source, $kind, user()["id"], "{}"],
        );
        $run = (int) db()->lastInsertId();
        foreach ($lines as $i => $original) {
            $ext = trim((string) $original[$mapping["external_id"]]);
            $fp = hash("sha256", json($original));
            if ($ext === "" || strlen($ext) > 120) {
                $report["errors"][] = [
                    "line" => $i + 2,
                    "error" =>
                        "Identificador original vacío o demasiado largo.",
                ];
                continue;
            }
            if (isset($seen[$ext])) {
                $report["errors"][] = [
                    "line" => $i + 2,
                    "external_id" => $ext,
                    "error" => "Identificador repetido dentro del archivo.",
                ];
                continue;
            }
            $seen[$ext] = true;
            $existing = sql(
                "SELECT fingerprint FROM migration_links WHERE tenant_id=? AND source=? AND kind=? AND external_id=?",
                [tid(), $source, $kind, $ext],
            )->fetch();
            if ($existing) {
                if (hash_equals($existing["fingerprint"], $fp)) {
                    $report["duplicates"]++;
                } else {
                    $report["errors"][] = [
                        "line" => $i + 2,
                        "external_id" => $ext,
                        "error" =>
                            "Ya se migró esta referencia y sus datos de origen cambiaron. Requiere conciliación manual; no se sobrescribió.",
                    ];
                }
                continue;
            }
            sql("SAVEPOINT migration_row");
            try {
                $local = null;
                $d = [];
                if ($kind === "archive") {
                    $report["archived"]++;
                } elseif ($kind === "user") {
                    foreach (["name", "email", "roles"] as $key) {
                        $d[$key] = trim(
                            (string) ($original[$mapping[$key] ?? ""] ??
                                ($defaults[$key] ?? "")),
                        );
                    }
                    $email = strtolower($d["email"]);
                    $r = array_values(
                        array_filter(
                            array_map("trim", explode(",", $d["roles"])),
                        ),
                    );
                    if (
                        !$d["name"] ||
                        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                        !$r ||
                        array_diff($r, array_keys(ROLES))
                    ) {
                        throw new RuntimeException(
                            "Nombre, email o roles inválidos. Usá los códigos de rol de SENUBIA separados por comas.",
                        );
                    }
                    $u = sql("SELECT id FROM users WHERE email=?", [
                        $email,
                    ])->fetch();
                    if ($u) {
                        $local = (int) $u["id"];
                        $member = sql(
                            "SELECT roles FROM memberships WHERE tenant_id=? AND user_id=?",
                            [tid(), $local],
                        )->fetch();
                        if (!$member && !user()["superadmin"]) {
                            throw new RuntimeException(
                                "La cuenta existe fuera de esta institución. Debe vincularla el SuperAdmin.",
                            );
                        }
                        if (
                            $member &&
                            array_diff($r, json_decode($member["roles"], true))
                        ) {
                            throw new RuntimeException(
                                "La cuenta existente tiene roles diferentes. Revisá sus permisos antes de migrarla.",
                            );
                        }
                        if (!$member) {
                            sql(
                                "INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)",
                                [tid(), $local, json($r)],
                            );
                        }
                    } else {
                        $password = bin2hex(random_bytes(12));
                        sql(
                            "INSERT INTO users(name,email,password_hash) VALUES(?,?,?)",
                            [
                                $d["name"],
                                $email,
                                password_hash($password, PASSWORD_DEFAULT),
                            ],
                        );
                        $local = (int) db()->lastInsertId();
                        sql(
                            "INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)",
                            [tid(), $local, json($r)],
                        );
                        $credentials[] = [
                            "email" => $email,
                            "temporary_password" => $password,
                        ];
                    }
                    $report["new"]++;
                } else {
                    foreach (modules()[$kind]["fields"] as $key => $spec) {
                        $type = explode("|", $spec)[1] ?? "";
                        $v =
                            $original[$mapping[$key] ?? ""] ??
                            ($defaults[$key] ?? "");
                        $v = trim((string) $v);
                        if ($type === "bool") {
                            $v = in_array(
                                strtolower($v),
                                [
                                    "1",
                                    "true",
                                    "si",
                                    "sí",
                                    "yes",
                                    "activo",
                                    "publicado",
                                ],
                                true,
                            );
                        } elseif (
                            $v !== "" &&
                            ($type === "user" || isset(modules()[$type]))
                        ) {
                            if (str_starts_with($v, "@")) {
                                $v = substr($v, 1);
                            } else {
                                $ref = sql(
                                    "SELECT local_id FROM migration_links WHERE tenant_id=? AND source=? AND kind=? AND external_id=?",
                                    [tid(), $source, $type, $v],
                                )->fetchColumn();
                                if (!$ref) {
                                    throw new RuntimeException(
                                        "Falta importar la referencia " .
                                            $type .
                                            " " .
                                            $v .
                                            " antes de este lote.",
                                    );
                                }
                                $v = (string) $ref;
                            }
                        }
                        $d[$key] = $v;
                    }
                    $d = validate($kind, $d);
                    allowed_write($kind, $d);
                    if ($kind === "student") {
                        if (
                            sql(
                                "SELECT id FROM resources WHERE tenant_id=? AND kind='student' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.document'))=?",
                                [tid(), $d["document"]],
                            )->fetch()
                        ) {
                            throw new RuntimeException(
                                "Ya existe ese documento en SENUBIA. Conciliá el legajo antes de importar.",
                            );
                        }
                        if (!empty($d["active"])) {
                            quota();
                        }
                    }
                    if (
                        $kind === "staff" &&
                        sql(
                            "SELECT id FROM resources WHERE tenant_id=? AND kind='staff' AND (JSON_UNQUOTE(JSON_EXTRACT(data,'$.clock_code'))=? OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.user_id'))=?)",
                            [tid(), $d["clock_code"], $d["user_id"]],
                        )->fetch()
                    ) {
                        throw new RuntimeException(
                            "Legajo o código del reloj ya vinculado.",
                        );
                    }
                    if ($kind === "payslip") {
                        $d["response"] = "Pendiente de respuesta";
                        $d["history"] = [];
                        $d["version"] = 1;
                    }
                    // No crea avisos masivos durante una migración histórica.
                    sql(
                        "INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,?,?,?)",
                        [tid(), $kind, json($d), user()["id"]],
                    );
                    $local = (int) db()->lastInsertId();
                    $report["new"]++;
                }
                sql(
                    "INSERT INTO migration_links(tenant_id,source,kind,external_id,local_id,fingerprint,original_data,run_id) VALUES(?,?,?,?,?,?,?,?)",
                    [
                        tid(),
                        $source,
                        $kind,
                        $ext,
                        $local,
                        $fp,
                        json($original),
                        $run,
                    ],
                );
                if (count($report["sample"]) < 10) {
                    $report["sample"][] = [
                        "line" => $i + 2,
                        "external_id" => $ext,
                        "data" => $kind === "archive" ? $original : $d,
                        "result" =>
                            $kind === "archive"
                                ? "Archivo de conservación, sin conversión operativa"
                                : "Validado",
                    ];
                }
                sql("RELEASE SAVEPOINT migration_row");
            } catch (Throwable $e) {
                sql("ROLLBACK TO SAVEPOINT migration_row");
                $report["errors"][] = [
                    "line" => $i + 2,
                    "external_id" => $ext,
                    "error" => $e->getMessage(),
                ];
            }
        }
        if ($preview || $report["errors"]) {
            db()->rollBack();
        } else {
            $report["committed"] = true;
            sql("UPDATE migration_runs SET report=? WHERE id=?", [
                json($report),
                $run,
            ]);
            audit("migration.committed", [
                "run_id" => $run,
                "source" => $source,
                "kind" => $kind,
                "new" => $report["new"],
                "archived" => $report["archived"],
                "duplicates" => $report["duplicates"],
            ]);
            db()->commit();
            $report["run_id"] = $run;
            $report["credentials"] = $credentials;
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        $GLOBALS["migration_validation"] = false;
        throw $e;
    } finally {
        $GLOBALS["migration_validation"] = false;
    }
    reply($report);
}
if ($action === "migration_export" && $method === "GET") {
    permit(["admin"]);
    $run = (int) ($_GET["run_id"] ?? 0);
    $rows = sql(
        "SELECT kind,external_id,local_id,original_data FROM migration_links WHERE tenant_id=? AND run_id=?",
        [tid(), $run],
    )->fetchAll();
    foreach ($rows as &$row) {
        $row["original_data"] = json_decode($row["original_data"], true);
    }
    reply(["run_id" => $run, "rows" => $rows]);
}
