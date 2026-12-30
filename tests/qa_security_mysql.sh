#!/bin/bash
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/.." && pwd); cd "$ROOT"
source tests/qa_cgi_helpers.sh
request POST action=login '{}' "" "" 0; assertStatus 403 "CSRF double empty blocked"
login qa-admin@example.invalid
EMAIL="qa-security-$(php -r 'echo bin2hex(random_bytes(5));')@example.invalid"
payload=$(php -r 'echo json_encode(["name"=>"QA security synthetic","email"=>$argv[1],"roles"=>["teacher"],"password"=>$argv[2]]);' "$EMAIL" "$PW")
request POST action=users "$payload" "$COOKIE" "$CSRF" 1
assertStatus 200 "crea cuenta ficticia por administrador"
UID_TEST=$(extract id);ADMIN_COOKIE="$COOKIE";ADMIN_CSRF="$CSRF"
login "$EMAIL"
TEACHER_COOKIE="$COOKIE";TEACHER_CSRF="$CSRF"
request POST action=users '{"name":"No permitido","email":"qa-invalid@example.invalid","roles":["admin"],"password":"12345678901234567890"}' "$COOKIE" "$CSRF" 1
assertStatus 403 "docente no crea administrador"
request POST action=users '{"id":5,"name":"No permitido","email":"qa-other@example.invalid","roles":["admin"]}' "$ADMIN_COOKIE" "$ADMIN_CSRF" 1
assertStatus 404 "administrador no cambia otra institución"
payload=$(php -r 'echo json_encode(["id"=>(int)$argv[1],"name"=>"QA security synthetic","email"=>$argv[2],"roles"=>["student"],"password"=>"short"]);' "$UID_TEST" "$EMAIL")
request POST action=users "$payload" "$ADMIN_COOKIE" "$ADMIN_CSRF" 1
assertStatus 400 "contraseña inválida no modifica rol"
request GET action=session "" "$TEACHER_COOKIE" "" 1
assertStatus 200 "sesión previa sigue vigente tras rechazo"
test "$(extract roles)" = '["teacher"]'
NEWPASS=$(php -r 'echo bin2hex(random_bytes(16));')
payload=$(php -r 'echo json_encode(["id"=>(int)$argv[1],"name"=>"QA security synthetic","email"=>$argv[2],"roles"=>["student"],"password"=>$argv[3]]);' "$UID_TEST" "$EMAIL" "$NEWPASS")
request POST action=users "$payload" "$ADMIN_COOKIE" "$ADMIN_CSRF" 1
assertStatus 200 "edición de rol/clave transaccional"
request GET action=session "" "$TEACHER_COOKIE" "" 1
assertStatus 401 "sesión anterior revocada"
PW="$NEWPASS"
login "$EMAIL"
test "$(extract roles)" = '["student"]'
echo "QA seguridad MySQL: OK"
