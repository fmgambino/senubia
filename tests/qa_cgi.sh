#!/bin/bash
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/.." && pwd)
cd "$ROOT"
php -r '$c=require "storage/config.php";if(!str_ends_with($c["db_name"],"_snb027qa")){fwrite(STDERR,"Refusing non-fixture DB\n");exit(1);}';
mkdir -p -m 700 storage/qa-sessions
TMP=$(mktemp -d "$ROOT/storage/qa-cgi.XXXXXX")
trap 'rm -rf "$TMP"' EXIT
PW=$(cat storage/test-password)
REQ="$TMP/response"; BODY="$TMP/body"
request() {
 local verb="$1" qs="$2" body="${3-}" cookie="${4-}" csrf="${5-}" tenant="${6-0}" script="${7-api.php}"
 local vars=(REDIRECT_STATUS=200 SCRIPT_FILENAME="$ROOT/public_html/$script" SCRIPT_NAME="/$script" REQUEST_METHOD="$verb" QUERY_STRING="$qs" REQUEST_URI="/$script?$qs" HTTP_HOST=127.0.0.1 SERVER_NAME=127.0.0.1 SERVER_PORT=80 REMOTE_ADDR=127.0.0.1 DOCUMENT_ROOT="$ROOT/public_html" CONTENT_TYPE=application/json CONTENT_LENGTH="${#body}" HTTP_COOKIE="$cookie" HTTP_X_CSRF_TOKEN="$csrf" HTTP_X_TENANT_ID="$tenant")
 printf '%s' "$body" | env "${vars[@]}" php-cgi -d session.save_path="$ROOT/storage/qa-sessions" > "$REQ"
 awk 'body{print}{if($0=="\r"||$0=="")body=1}' "$REQ" > "$BODY"
 STATUS=$(sed -n 's/^Status: \([0-9][0-9][0-9]\).*/\1/p' "$REQ" | head -1); STATUS=${STATUS:-200}
 NEW_COOKIE=$(sed -n 's/^Set-Cookie: \(SENUBIASESSID=[^;]*\);.*/\1/p' "$REQ" | head -1)
}
assertStatus() { if [ "$STATUS" != "$1" ]; then printf 'FAIL %s expected %s got %s: ' "$2" "$1" "$STATUS"; php -r '$x=json_decode(file_get_contents($argv[1]),true);echo ($x["error"]??"no JSON error")."\n";' "$BODY"; exit 1; fi; echo "PASS $2 (HTTP $STATUS)"; }
extract() { php -r '$a=json_decode(file_get_contents($argv[1]),true);$v=$a[$argv[2]]??null;echo is_array($v)?json_encode($v):(string)$v;' "$BODY" "$1"; }
login() {
 request GET action=session
 assertStatus 200 "sesión anónima"
 COOKIE="$NEW_COOKIE"; CSRF=$(extract csrf)
 test "${#CSRF}" -eq 64; test -n "$COOKIE"
 local payload; payload=$(php -r 'echo json_encode(["email"=>$argv[1],"password"=>$argv[2]]);' "$1" "$PW")
 request POST action=login "$payload" "$COOKIE" "$CSRF"
 assertStatus 200 "login $1"
 test "$(extract ok)" = 1
 COOKIE="${NEW_COOKIE:-$COOKIE}"
 request GET action=session "" "$COOKIE"
 assertStatus 200 "sesión autenticada $1"
 CSRF=$(extract csrf); TENANT=$(extract tenant_id)
 TENANT=${TENANT:-0}
}
request GET "" "" "" "" 0 index.php
assertStatus 200 "inicio"
grep -q 'SENUBIA' "$BODY"
login qa-super@example.invalid
request GET action=plans "" "$COOKIE" "$CSRF" 0
assertStatus 200 "planes SuperAdmin"
request GET action=updates_status "" "$COOKIE" "$CSRF" 0
assertStatus 200 "Sistema / Actualizaciones"
request GET action=tenants "" "$COOKIE" "$CSRF" 0
assertStatus 200 "instituciones SuperAdmin"
request POST action=select_tenant '{"id":1}' "$COOKIE" "$CSRF" 0
assertStatus 200 "selección institución SuperAdmin"
login qa-teacher@example.invalid
request POST action=select_tenant '{"id":2}' "$COOKIE" "$CSRF" 1
assertStatus 403 "docente sin acceso a otra institución"
request GET action=tenants "" "$COOKIE" "$CSRF" 1
assertStatus 403 "docente sin SuperAdmin"
request POST action=select_tenant '{"id":1}' "$COOKIE" "" 1
assertStatus 403 "CSRF ausente"
request GET action=session "" "$COOKIE" "$CSRF" 2
# Session only returns authenticated user's institution; explicit check of actual tenant
assertStatus 200 "sesión docente"
test "$(extract tenant_id)" = 1
login qa-admin@example.invalid
request GET action=plans "" "$COOKIE" "$CSRF" 1
assertStatus 200 "planes para administrador institucional"
echo "QA CGI: OK"
