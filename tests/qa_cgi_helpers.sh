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
