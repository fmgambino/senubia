#!/bin/bash
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/.." && pwd);cd "$ROOT"
source tests/qa_cgi_helpers.sh
login qa-super@example.invalid
request GET 'action=payment_settings&scope=platform&environment=production' "" "$COOKIE" "$CSRF" 0
assertStatus 200 "configuración de Suscripciones";test "$(extract api)" = subscriptions;test "$(extract enabled)" = ""
request POST 'action=payment_settings&scope=platform&environment=test' '{"enabled":false,"public_key":"TEST-QApublickey","access_token":"TEST-QAdummyToken","webhook_secret":"synthetic-QA-secret","application_id":"QA-APP","client_id":"QA-CLIENT","client_secret":"syntheticclient"}' "$COOKIE" "$CSRF" 0
assertStatus 200 "guardar credenciales ficticias sin activarlas"
request GET 'action=payment_settings&scope=platform&environment=test' "" "$COOKIE" "$CSRF" 0
assertStatus 200 "credenciales de test separadas y no expuestas"
test "$(extract has_access_token)" = 1
! grep -q 'QAdummyToken\|synthetic-QA-secret\|syntheticclient' "$BODY"
for months in 1 3 6 12; do
  payload=$(printf '{"plan_id":1,"months":%s,"price":%s,"currency":"ARS","discount":10,"enabled":true}' "$months" "$((1000*months))")
  request POST action=billing_cycle "$payload" "$COOKIE" "$CSRF" 0
  assertStatus 200 "configura ciclo $months meses"
  test "$(extract final_price)" = "$((900*months)).00"
done
request POST action=billing_cycle '{"plan_id":1,"months":2,"price":1000,"currency":"ARS","discount":0,"enabled":true}' "$COOKIE" "$CSRF" 0
assertStatus 422 "rechaza ciclo 2 meses"
request POST 'action=banks&scope=platform' '{"bank":"QA test","holder":"QA ficticio","cbu":"1111111111111111111111","alias":"QA.SIN.COBRO","active":true}' "$COOKIE" "$CSRF" 0
assertStatus 200 "cuenta de transferencia ficticia";BANK=$(extract id)
request GET 'action=subscription_overview&scope=platform' "" "$COOKIE" "$CSRF" 0
assertStatus 200 "SuperAdmin ve instituciones y estado"
login qa-admin@example.invalid
PAYMENT=0
for months in 1 3 6 12; do
  KEY="QA-027-$(php -r 'echo bin2hex(random_bytes(12));')"
  payload=$(printf '{"purpose":"subscription","plan_id":1,"months":%s,"request_key":"%s"}' "$months" "$KEY")
  request POST action=payments "$payload" "$COOKIE" "$CSRF" 1
  assertStatus 200 "crea orden interna recurrente $months meses (sin proveedor)"
  PAYMENT=$(extract id);test "$(extract status)" = pending
  test "$(extract amount)" = "$((900*months)).00"
  request POST action=payments "$payload" "$COOKIE" "$CSRF" 1
  assertStatus 200 "misma clave no duplica $months meses";test "$(extract id)" = "$PAYMENT"
done
request GET "action=payment_options&id=$PAYMENT" "" "$COOKIE" "$CSRF" 1
assertStatus 200 "transferencia disponible; Mercado Pago aún deshabilitado"
test "$(extract recurring)" = 1;test "$(extract mercadopago)" = ""
request POST action=checkout "{\"id\":$PAYMENT,\"environment\":\"production\"}" "$COOKIE" "$CSRF" 1
assertStatus 422 "checkout bloqueado sin consentimiento"
request POST action=checkout "{\"id\":$PAYMENT,\"environment\":\"production\",\"recurring_consent\":true}" "$COOKIE" "$CSRF" 1
assertStatus 409 "checkout bloqueado sin credenciales válidas"
request POST action=checkout "{\"id\":$PAYMENT,\"environment\":\"test\",\"recurring_consent\":true}" "$COOKIE" "$CSRF" 1
assertStatus 403 "docente/admin institucional no activa entorno de prueba"
request GET 'action=subscription_history&scope=tenant&tenant_id=2' "" "$COOKIE" "$CSRF" 1
assertStatus 404 "historial de otro tenant bloqueado"
request GET 'action=subscription_history&scope=tenant&tenant_id=1' "" "$COOKIE" "$CSRF" 1
assertStatus 200 "historial propio accesible"
request POST action=transfer "{\"id\":$PAYMENT,\"bank_id\":$BANK,\"file_id\":0}" "$COOKIE" "$CSRF" 1
assertStatus 400 "transferencia sin comprobante rechazada"
# Upload a synthetic receipt via the actual file.php CGI multipart endpoint.
BOUND="QA-boundary-027"
printf -- '--%s\r\nContent-Disposition: form-data; name="purpose"\r\n\r\nproof\r\n--%s\r\nContent-Disposition: form-data; name="file"; filename="QA-ficticio.txt"\r\nContent-Type: text/plain\r\n\r\nCOMPROBANTE FICTICIO DE PRUEBA; SIN TRANSFERENCIA REAL.\r\n--%s--\r\n' "$BOUND" "$BOUND" "$BOUND" > "$TMP/multipart"
env REDIRECT_STATUS=200 SCRIPT_FILENAME="$ROOT/public_html/file.php" SCRIPT_NAME=/file.php REQUEST_METHOD=POST QUERY_STRING='' REQUEST_URI=/file.php HTTP_HOST=127.0.0.1 SERVER_NAME=127.0.0.1 SERVER_PORT=80 REMOTE_ADDR=127.0.0.1 DOCUMENT_ROOT="$ROOT/public_html" CONTENT_TYPE="multipart/form-data; boundary=$BOUND" CONTENT_LENGTH="$(wc -c < "$TMP/multipart")" HTTP_COOKIE="$COOKIE" HTTP_X_CSRF_TOKEN="$CSRF" HTTP_X_TENANT_ID=1 php-cgi -d session.save_path="$ROOT/storage/qa-sessions" < "$TMP/multipart" > "$REQ"
awk 'body{print}{if($0=="\r"||$0=="")body=1}' "$REQ" > "$BODY"
STATUS=$(sed -n 's/^Status: \([0-9][0-9][0-9]\).*/\1/p' "$REQ" | head -1);STATUS=${STATUS:-200}
assertStatus 200 "carga real de comprobante QA";FILE=$(extract id)
request POST action=transfer "{\"id\":$PAYMENT,\"bank_id\":$BANK,\"file_id\":$FILE}" "$COOKIE" "$CSRF" 1
assertStatus 200 "transferencia enviada a revisión"
request POST action=review_payment "{\"id\":$PAYMENT,\"decision\":\"approve\",\"note\":\"QA\"}" "$COOKIE" "$CSRF" 1
assertStatus 403 "admin institucional no aprueba cobro de plataforma"
login qa-super@example.invalid
request POST action=review_payment "{\"id\":$PAYMENT,\"decision\":\"approve\",\"note\":\"comprobante ficticio QA\"}" "$COOKIE" "$CSRF" 0
assertStatus 200 "solo SuperAdmin aprueba transferencia"
request GET 'action=subscription_history&scope=platform&tenant_id=1' "" "$COOKIE" "$CSRF" 0
assertStatus 200 "historial de pagos aprobados plataforma"
php -r '$a=json_decode(file_get_contents($argv[1]),true); foreach($a["payments"] as $p)if((string)$p["id"]===$argv[2]&&$p["status"]==="paid"&&$p["method"]==="transfer"){echo "PASS estado de pago y medio confirmados\n";exit;}exit(1);' "$BODY" "$PAYMENT"
request POST 'action=webhook&owner=0&mp_env=test&data.id=QA-ficticio' '{"type":"subscription_preapproval","live_mode":false}' "" "" 0
assertStatus 401 "webhook sin firma no aceptado"
echo "QA billing CGI: OK; sin llamadas reales de pago."
