#!/bin/bash
# Exercises genuine upload parser + grade API, never against a live database.
set -euo pipefail
export LC_ALL=C
ROOT=$(cd "$(dirname "$0")/.." && pwd); cd "$ROOT"
source tests/qa_cgi_helpers.sh
read -r COURSE STUDENT <<< "$(php -r '$d=json_decode(file_get_contents("storage/qa-ids.json"),true);echo $d["course_b"]." ".$d["student_b"]."\n";')"
php -r 'require "app/bootstrap.php";require "app/extension.php";if(!str_ends_with(config()["db_name"],"_snb027qa"))exit(1);$i=json_decode(file_get_contents("storage/qa-ids.json"),true);sql("DELETE FROM resources WHERE tenant_id=2 AND kind=\x27grade\x27");sql("DELETE FROM snb_grade_windows WHERE tenant_id=2");sql("INSERT INTO snb_grade_windows(tenant_id,course_id,school_year,period,opens_at,closes_at,enabled,created_by) VALUES(2,?,\x272026\x27,\x271° Trimestre\x27,?,?,1,5)",[$i["course_b"],time()-3600,time()+3600]);'
login qa-other@example.invalid
test "$TENANT" = 2
upload() {
 local path="$1" filename="$2" mime="$3"
 local boundary=snb027QAformBoundary multipart="$TMP/multipart"
 { printf '%s\r\n' "--$boundary"; printf 'Content-Disposition: form-data; name="sheet"; filename="%s"\r\n' "$filename"; printf 'Content-Type: %s\r\n\r\n' "$mime"; cat "$path"; printf '\r\n--%s--\r\n' "$boundary"; } > "$multipart"
 local len;len=$(wc -c < "$multipart" | tr -d ' ')
 local vars=(REDIRECT_STATUS=200 SCRIPT_FILENAME="$ROOT/public_html/api.php" SCRIPT_NAME=/api.php REQUEST_METHOD=POST QUERY_STRING=action=grade_sheet_parse REQUEST_URI=/api.php?action=grade_sheet_parse HTTP_HOST=127.0.0.1 SERVER_NAME=127.0.0.1 SERVER_PORT=80 REMOTE_ADDR=127.0.0.1 DOCUMENT_ROOT="$ROOT/public_html" CONTENT_TYPE="multipart/form-data; boundary=$boundary" CONTENT_LENGTH="$len" HTTP_COOKIE="$COOKIE" HTTP_X_CSRF_TOKEN="$CSRF" HTTP_X_TENANT_ID=2)
 env "${vars[@]}" php-cgi -d session.save_path="$ROOT/storage/qa-sessions" < "$multipart" > "$REQ"
 awk 'body{print}{if($0=="\r"||$0=="")body=1}' "$REQ" > "$BODY"
 STATUS=$(sed -n 's/^Status: \([0-9][0-9][0-9]\).*/\1/p' "$REQ" | head -1); STATUS=${STATUS:-200}
}
assertKey() {
 php -r '$a=json_decode(file_get_contents($argv[1]),true);$key=$argv[2];if((string)($a[$key]??"missing")!==$argv[3]){echo "FAIL ".$key." expected ".$argv[3].", got ".json_encode($a[$key]??null)."\n";exit(1);}echo "PASS ".$key." = ".$argv[3]."\n";' "$BODY" "$1" "$2"
}
payloadFromUpload() {
 BASE=$(php -r '$a=json_decode(file_get_contents($argv[1]),true);if(($a["rows"][1][0]??null)!==$argv[3])throw new Exception("Unexpected uploaded student");$g=$a["rows"][1][1]??"";echo json_encode(["course_id"=>(int)$argv[2],"period"=>"1° Trimestre","category"=>"Aptitudes","concept"=>"Importación QA","items"=>[["student_id"=>(int)$argv[3],"grade"=>$g]],"published"=>false]);' "$BODY" "$COURSE" "$STUDENT")
}
preview() {
 local p; p=$(php -r '$d=json_decode($argv[1],true);$d["preview"]=true;echo json_encode($d);' "$BASE")
 request POST action=grades_batch "$p" "$COOKIE" "$CSRF" 2
}
commit() {
 local replace="$1" expected="$2" p
 p=$(php -r '$d=json_decode($argv[1],true);$d["replace"]=$argv[2]==="yes";if($argv[3]!=="omit")$d["expected"]=json_decode($argv[3],true);echo json_encode($d);' "$BASE" "$replace" "$expected")
 request POST action=grades_batch "$p" "$COOKIE" "$CSRF" 2
}
matrixCell() {
 request GET "action=grade_matrix028&course_id=$COURSE" "" "$COOKIE" "$CSRF" 2
 assertStatus 200 "matriz posterior a importación"
 php -r '$a=json_decode(file_get_contents($argv[1]),true);$v=$a[0]["cells"][0];$e=$argv[2];if($e==="null"?$v!==null:abs($v-(float)$e)>0.00001){echo "FAIL promedio Aptitudes: ".json_encode($v)."\n";exit(1);}echo "PASS Aptitudes = ".$e."\n";' "$BODY" "$1"
}
makeXlsx() {
 php -r '$z=new ZipArchive();$z->open($argv[1],ZipArchive::CREATE|ZipArchive::OVERWRITE);$g=$argv[3];$cell=$g===""?"":"<c r=\"B2\"><v>".$g."</v></c>";$s="<?xml version=\"1.0\" encoding=\"UTF-8\"?><worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><sheetData><row r=\"1\"><c r=\"A1\" t=\"inlineStr\"><is><t>ID</t></is></c><c r=\"B1\" t=\"inlineStr\"><is><t>Nota</t></is></c></row><row r=\"2\"><c r=\"A2\"><v>".$argv[2]."</v></c>".$cell."</row></sheetData></worksheet>";$z->addFromString("xl/worksheets/sheet1.xml",$s);$z->close();' "$TMP/notes.xlsx" "$STUDENT" "$1"
}
printf 'ID;Nota\n%s;7,50\n' "$STUDENT" > "$TMP/notes.csv"
upload "$TMP/notes.csv" notes.csv text/csv;assertStatus 200 "CSV multipart real con decimal coma"
payloadFromUpload;preview;assertStatus 200 "vista previa CSV válida";assertKey created 1;EXPECTED=$(extract expected)
commit no omit;assertStatus 409 "rechaza commit sin revisiones de vista previa"
commit no "$EXPECTED";assertStatus 200 "importación CSV real";assertKey created 1;matrixCell 7.5
makeXlsx 8.25
upload "$TMP/notes.xlsx" notes.xlsx application/vnd.openxmlformats-officedocument.spreadsheetml.sheet;assertStatus 200 "XLSX multipart real"
payloadFromUpload;preview;assertStatus 200 "vista previa Excel";assertKey updated 1;EXPECTED=$(extract expected)
commit no "$EXPECTED";assertStatus 409 "no sobrescribe sin autorización de reemplazo"
commit yes "$EXPECTED";assertStatus 200 "Excel actualiza";assertKey updated 1;matrixCell 8.25
# Reusing an earlier revision must fail.
commit yes "$EXPECTED";assertStatus 409 "concurrencia importación"
printf 'ID;Nota\n%s;0\n' "$STUDENT" > "$TMP/notes.csv"
upload "$TMP/notes.csv" notes.csv text/csv;assertStatus 200 "CSV cero"
payloadFromUpload;preview;assertStatus 200 "vista previa eliminar por cero";assertKey deleted 1;EXPECTED=$(extract expected)
commit yes "$EXPECTED";assertStatus 200 "cero elimina por CSV";assertKey deleted 1;matrixCell null
makeXlsx 6.5
upload "$TMP/notes.xlsx" notes.xlsx application/vnd.openxmlformats-officedocument.spreadsheetml.sheet;assertStatus 200 "XLSX recrear nota"
payloadFromUpload;preview;assertStatus 200 "Excel nueva nota";EXPECTED=$(extract expected)
commit yes "$EXPECTED";assertStatus 200 "Excel crea nota";matrixCell 6.5
makeXlsx ""
upload "$TMP/notes.xlsx" notes.xlsx application/vnd.openxmlformats-officedocument.spreadsheetml.sheet;assertStatus 200 "XLSX celda vacía"
payloadFromUpload;preview;assertStatus 200 "vista previa eliminar por vacío";assertKey deleted 1;EXPECTED=$(extract expected)
commit yes "$EXPECTED";assertStatus 200 "Excel vacío elimina";matrixCell null
printf 'ID;Nota\n%s;10,50\n' "$STUDENT" > "$TMP/notes.csv"
upload "$TMP/notes.csv" notes.csv text/csv;assertStatus 200 "CSV fuera de rango parseado"
payloadFromUpload;preview;assertStatus 422 "CSV fuera de rango rechazado antes de escribir"
makeXlsx 0.5
upload "$TMP/notes.xlsx" notes.xlsx application/vnd.openxmlformats-officedocument.spreadsheetml.sheet;assertStatus 200 "XLSX fuera de rango parseado"
payloadFromUpload;preview;assertStatus 422 "Excel fuera de rango rechazado"
echo "QA importación CGI: OK"
