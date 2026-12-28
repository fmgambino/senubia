<?php
// Controlador attendance; incluido únicamente por public/api.php.
if ($action === "import_attendance" && $method === "POST") {
    writable();
    permit(["admin", "hr"]);
    $b = input();
    $clock = resource((int) ($b["clock_id"] ?? 0), "clock")["data"];
    $csv = $b["csv"] ?? "";
    if (strlen($csv) > 2000000) {
        fail("Archivo demasiado grande.");
    }
    $preview = !empty($b["preview"]);
    $sep =
        ["Coma" => ",", "Punto y coma" => ";", "Tabulación" => "\t"][
            $clock["separator"]
        ] ?? ",";
    $f = fopen("php://temp", "r+");
    fwrite($f, preg_replace('/^\xEF\xBB\xBF/', "", $csv));
    rewind($f);
    $headers = fgetcsv($f, 0, $sep, '"', "");
    if (!$headers) {
        fail("Archivo vacío.");
    }
    $headers = array_map("trim", $headers);
    $col = function (string $name) use ($headers) {
        return $name === "" ? false : array_search($name, $headers, true);
    };
    $ec = $col($clock["employee_column"]);
    $dc = $col($clock["date_column"]);
    $tc = $col($clock["time_column"]);
    $ev = $col($clock["event_column"]);
    if ($ec === false || $dc === false || $tc === false) {
        fail("Los encabezados no coinciden con la plantilla.");
    }
    try {
        $zone = new DateTimeZone($clock["timezone"]);
    } catch (Throwable) {
        fail("Zona horaria inválida.");
    }
    $staff = [];
    foreach (
        sql("SELECT data FROM resources WHERE tenant_id=? AND kind='staff'", [
            tid(),
        ])->fetchAll()
        as $r
    ) {
        $d = json_decode($r["data"], true);
        $staff[(string) $d["clock_code"]] = $d["user_id"];
    }
    $ok = [];
    $errors = [];
    $duplicates = 0;
    $seen = [];
    $line = 1;
    while (($row = fgetcsv($f, 0, $sep, '"', "")) !== false) {
        $line++;
        if (count($ok) + count($errors) > 10000) {
            fail("Importá como máximo 10.000 filas por lote.");
        }
        if ($row === [null]) {
            continue;
        }
        $code = trim($row[$ec] ?? "");
        $day = trim($row[$dc] ?? "");
        $tm = trim($row[$tc] ?? "");
        $dt = DateTimeImmutable::createFromFormat(
            "!" . $clock["date_format"] . " H:i:s",
            $day . " " . (strlen($tm) === 5 ? $tm . ":00" : $tm),
            $zone,
        );
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            !isset($staff[$code]) ||
            !$dt ||
            ($dateErrors &&
                ($dateErrors["warning_count"] || $dateErrors["error_count"]))
        ) {
            $errors[] = [
                "line" => $line,
                "error" => "Empleado sin vincular o fecha/hora inválida.",
            ];
            continue;
        }
        $event = $ev !== false ? trim($row[$ev] ?? "") : "Marcación";
        $key = hash(
            "sha256",
            tid() .
                "|" .
                $b["clock_id"] .
                "|" .
                $staff[$code] .
                "|" .
                $dt->format(DATE_ATOM) .
                "|" .
                $event,
        );
        if (
            isset($seen[$key]) ||
            sql(
                "SELECT id FROM resources WHERE tenant_id=? AND kind='punch' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.import_key'))=?",
                [tid(), $key],
            )->fetch()
        ) {
            $duplicates++;
            continue;
        }
        $seen[$key] = true;
        $ok[] = [
            "user_id" => (string) $staff[$code],
            "date" => $dt->format("Y-m-d"),
            "time" => $dt->format("H:i:s"),
            "event" => $event ?: "Marcación",
            "source" => $clock["name"],
            "notes" => "",
            "import_key" => $key,
            "clock_id" => (int) $b["clock_id"],
        ];
    }
    fclose($f);
    if (!$preview) {
        db()->beginTransaction();
        try {
            sql("SELECT id FROM tenants WHERE id=? FOR UPDATE", [tid()]);
            $inserted = 0;
            foreach ($ok as $d) {
                if (
                    sql(
                        "SELECT id FROM resources WHERE tenant_id=? AND kind='punch' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.import_key'))=?",
                        [tid(), $d["import_key"]],
                    )->fetch()
                ) {
                    $duplicates++;
                    continue;
                }
                sql(
                    "INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,'punch',?,?)",
                    [tid(), json($d), user()["id"]],
                );
                $inserted++;
            }
            audit("attendance.imported", [
                "inserted" => $inserted,
                "duplicates" => $duplicates,
                "errors" => count($errors),
            ]);
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }
    reply([
        "preview" => $preview,
        "valid" => count($ok),
        "inserted" => $preview ? 0 : $inserted,
        "duplicates" => $duplicates,
        "errors" => $errors,
        "sample" => array_slice($ok, 0, 10),
    ]);
}
