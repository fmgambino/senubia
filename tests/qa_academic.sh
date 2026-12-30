#!/bin/bash
# Use actual API routes via PHP CGI against an isolated fixture database only.
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/.." && pwd); cd "$ROOT"
# Shared helpers above the home check.
source tests/qa_cgi_helpers.sh
php -r 'require "app/bootstrap.php"; require "app/extension.php";if(!str_ends_with(config()["db_name"],"_snb027qa"))exit(1);sql("DELETE FROM resources WHERE tenant_id=1 AND kind=\x27grade\x27");'
read -r COURSE OTHER STUDENT OTHERSTUDENT <<< "$(php -r '$d=json_decode(file_get_contents("storage/qa-ids.json"),true);echo implode(" ",$d)."\n";')"
login qa-teacher@example.invalid
grade() {
 local period="$1" cat="$2" concept="$3" value="$4" rev="${5-0}" id="${6-0}" course="${7-$COURSE}" sid="${8-$STUDENT}"
 local payload; payload=$(php -r 'echo json_encode(["course_id"=>(int)$argv[1],"student_id"=>(int)$argv[2],"period"=>$argv[3],"category"=>$argv[4],"concept"=>$argv[5],"grade"=>$argv[6]==="null"?null:$argv[6],"rev"=>(int)$argv[7],"id"=>(int)$argv[8]]);' "$course" "$sid" "$period" "$cat" "$concept" "$value" "$rev" "$id")
 request POST action=grade_matrix028 "$payload" "$COOKIE" "$CSRF" 1
}
cell() {
 php -r '$a=json_decode(file_get_contents($argv[1]),true);$v=$a[0]["cells"][(int)$argv[2]]??null;$expected=$argv[3];if($expected==="null"?$v!==null:($v===null||abs((float)$v-(float)$expected)>0.00001)){echo "FAIL cell ".$argv[2].": ".json_encode($v)." expected ".$expected."\n";exit(1);}echo "PASS cell ".$argv[2]." = ".$expected."\n";' "$BODY" "$1" "$2"
}
findRec() {
 php -r '$a=json_decode(file_get_contents($argv[1]),true);foreach($a[0]["records"] as $r)if($r["period"]===$argv[2]&&$r["category"]===$argv[3]&&($r["concept"]===$argv[4]||str_ends_with($r["concept"]," · ".$argv[4]))){echo $r["id"]." ".$r["rev"]."\n";exit;} exit(1);' "$BODY" "$1" "$2" "$3"
}
P='1° Trimestre'; R='Recuperación 1° Trimestre'
grade "$P" Aptitudes A1 5.6;assertStatus 200 "aptitudes 5,6";cell 5 null
grade "$P" Responsabilidades R1 2;assertStatus 200 "responsabilidades 2"
grade "$P" 'Trabajos Prácticos' TP1 7;assertStatus 200 "TP 7"
grade "$P" Oficial 'Nota trimestral' 5;assertStatus 200 "examen 5";cell 5 4.90
grade "$R" Oficial 'Nota de recuperación' 4;assertStatus 200 "recuperación 4";cell 5 5
read -r RID REV <<< "$(findRec "$R" Oficial 'Nota de recuperación')"
grade "$R" Oficial 'Nota de recuperación' 8 "$REV" "$RID";assertStatus 200 "recuperación corregida a 8";cell 5 8
read -r RID REV <<< "$(findRec "$R" Oficial 'Nota de recuperación')"
grade "$R" Oficial 'Nota de recuperación' 0 "$REV" "$RID";assertStatus 200 "cero elimina recuperación";cell 4 null;cell 5 4.9
read -r AID AREV <<< "$(findRec "$P" Aptitudes A1)"
grade "$P" Aptitudes A1 7 "$AREV" "$AID";assertStatus 200 "editar actividad por ID";cell 0 7
grade "$P" Aptitudes A2 8;assertStatus 200 "actividad 2"
grade "$P" Aptitudes A3 10;assertStatus 200 "actividad 3";cell 0 8.33
read -r AID AREV <<< "$(findRec "$P" Aptitudes A3)"
grade '2° Trimestre' Aptitudes 'A3 renombrada' 10 "$AREV" "$AID";assertStatus 200 "mover y renombrar sin duplicar";cell 0 7.5;cell 6 10
read -r NEWID NEWREV <<< "$(findRec '2° Trimestre' Aptitudes 'A3 renombrada')";test "$NEWID" = "$AID"
grade '2° Trimestre' Aptitudes 'A3 renombrada' null "$NEWREV" "$NEWID";assertStatus 200 "eliminar actividad por ID";cell 6 null
grade "$P" Aptitudes 'Inválida' 11;assertStatus 422 "rechaza nota superior a 10"
grade '3° Trimestre' Aptitudes 'Cerrada' 8;assertStatus 403 "ventana cerrada docente"
grade "$P" Aptitudes 'Otra institución' 8 0 0 "$OTHER" "$OTHERSTUDENT";assertStatus 404 "curso de otro tenant no accesible"
request GET "action=grade_matrix028&course_id=$COURSE" "" "$COOKIE" "$CSRF" 1
assertStatus 200 "matriz persistida y recalculada"
read -r AID AREV <<< "$(findRec "$P" Aptitudes A1)"
grade "$P" Aptitudes A1 10 "$((AREV-1))" "$AID";assertStatus 409 "revisión vencida rechazada"
login qa-admin@example.invalid
grade '3° Trimestre' Aptitudes 'Cerrada' 8;assertStatus 403 "ventana cerrada administrador"
login qa-student@example.invalid
request GET "action=grade_matrix028&course_id=$COURSE" "" "$COOKIE" "$CSRF" 1
assertStatus 403 "alumno no modifica planilla docente"
php -r 'require "app/bootstrap.php";require "app/extension.php";if(!str_ends_with(config()["db_name"],"_snb027qa"))exit(1);foreach(["grade.created","grade.updated","grade.cleared"] as $v){$n=sql("SELECT COUNT(*) FROM audit WHERE action=?",[$v])->fetchColumn();if(!$n)throw new Exception("audit missing ".$v);echo "PASS auditoría ".$v."\n";}'
echo "QA académico CGI: OK"
