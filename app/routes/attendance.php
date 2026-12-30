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

if($action==='student_attendance0220'){
 permit(['admin','preceptor','teacher']);
 if(!module_permission('student_attendance','write'))fail('Sin permiso de asistencia.',403);
 $body=$method==='POST'?input():$_GET;$cid=(int)($body['course_id']??0);
 $c=resource($cid,'course')['data'];
 if(!has(['admin','preceptor'])&&(int)$c['teacher_id']!==(int)user()['id'])fail('Curso fuera de tu asignación.',403);
 $roster=[];
 foreach(sql("SELECT data FROM resources WHERE tenant_id=? AND kind='enrollment' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.course_id'))=?",[tid(),$cid])->fetchAll() as $r){
 $d=json_decode($r['data'],true);if(($d['status']??'')==='Retirado')continue;$s=resource((int)$d['student_id'],'student');$roster[(int)$s['id']]=['id'=>(int)$s['id'],'name'=>$s['data']['name'],'document'=>$s['data']['document']??'','matricula'=>$s['data']['matricula']??$s['id']];}
 $load=function()use($cid){$out=[];foreach(sql("SELECT id,rev,data FROM resources WHERE tenant_id=? AND kind='student_attendance' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.course_id'))=?",[tid(),$cid])->fetchAll() as $r){$d=json_decode($r['data'],true);$out[]=$d+['id'=>(int)$r['id'],'rev'=>(int)$r['rev']];}return $out;};
 if($method==='POST'){
 writable(true);$date=(string)($body['date']??'');$n=filter_var($body['class_number']??null,FILTER_VALIDATE_INT);$term=(int)($body['term']??0);$marks=$body['marks']??[];
 $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
 if(!$dt||$dt->format('Y-m-d')!==$date||(!is_demo_tenant()&&substr($date,0,4)!==(string)$c['year'])||$n<1||$n>1000||!in_array($term,[1,2,3],true)||!is_array($marks)||count($marks)!==count($roster)||!$roster)fail('Clase, fecha o listado inválido.');
 foreach($roster as $id=>$s){
 $m=$marks[$id]??null;if(is_string($m))$m=['status'=>$m==='Justificada'?'Ausente':$m,'justified'=>$m==='Justificada'];
 if(!is_array($m)||!in_array($m['status']??null,['Presente','Ausente','Tardanza'],true))fail('Asistencia incompleta.');
 $status=$m['status'];$just=$status!=='Presente'&&!empty($m['justified']);$arrival=$status==='Tardanza'?trim((string)($m['arrival']??'')):'';
 if($status==='Tardanza'&&!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$arrival))fail('Indicá la hora de llegada de cada tardanza.');
 $reason=$just?trim((string)($m['reason']??'')):'';
 if(strlen($reason)>1000)fail('Motivo demasiado largo.');
 $marks[$id]=['status'=>$status,'justified'=>$just,'arrival'=>$arrival,'reason'=>$reason];
 }
 allowed_write('student_attendance',['course_id'=>$cid]);
 db()->beginTransaction();try{
 sql('SELECT id FROM tenants WHERE id=? FOR UPDATE',[tid()]);$old=[];
 foreach($load() as $r){$rn=(int)($r['class_number']??0);if($rn===$n&&substr($r['date'],0,4)===substr($date,0,4)&&$r['date']!==$date)throw new RuntimeException('Número de clase ya utilizado en otra fecha.');if($r['date']===$date&&($rn===$n||$rn===0)){if(isset($old[$r['student_id']]))throw new RuntimeException('Registros duplicados: revisar historial.');$old[$r['student_id']]=$r;}}
 foreach($roster as $id=>$s){$r=$old[$id]??null;$d=['course_id'=>$cid,'student_id'=>$id,'date'=>$date,'class_number'=>$n,'term'=>$term,'notes'=>$r['notes']??'']+$marks[$id];
 if($r)sql('UPDATE resources SET data=?,rev=rev+1 WHERE tenant_id=? AND id=?',[json($d),tid(),$r['id']]);else sql("INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,'student_attendance',?,?)",[tid(),json($d),user()['id']]);}
 audit('student_attendance.class.saved',['course_id'=>$cid,'date'=>$date,'class_number'=>$n,'count'=>count($roster)]);db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();fail($e->getMessage(),409);}
 }
 reply(['students'=>array_values($roster),'records'=>$load()]);
}
