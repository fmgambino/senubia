#!/bin/sh
# Disposable route fixture: actual app/API PHP code with SQLite substituted ONLY in a temp copy.
# MySQL-specific concurrency and HTTP headers are not covered by this fixture.
set -eu
cd "$(dirname "$0")/.."
root=$(mktemp -d /tmp/snb27-security-XXXXXX)
test -d "$root"
trap 'rm -rf "$root"' EXIT HUP INT TERM
cp -a app public_html database version.json "$root/"
mkdir -p "$root/storage/private" "$root/storage/sessions"
touch "$root/.security-test-only" "$root/storage/installed.lock"
for v in 020 021 022 023 025 026 027 027-billing 027-billing2 028; do touch "$root/storage/schema-$v.lock"; done
cat > "$root/storage/config.php" <<'PHP'
<?php return ['base_url'=>'https://qa.invalid/','key'=>base64_encode(str_repeat('Q',32))];
PHP
node - "$root" <<'NODE'
const fs=require('fs'),p=process.argv[2]+'/app/bootstrap.php';let s=fs.readFileSync(p,'utf8');
const start=s.indexOf('function db(): PDO'),end=s.indexOf('function sql(',start);if(start<0||end<0)throw Error('fixture anchors');
s=s.slice(0,start)+'function db(): PDO { static $p; if(!$p)$p=new PDO("sqlite:".ROOT."/fixture.sqlite",null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);return $p;}\n'+s.slice(end);
s=s.replace('$s = db()->prepare($q);','$q=preg_replace("/\\\\s+FOR UPDATE$/i","",$q);if($q==="INSERT INTO snb_settings(scope_id,data) VALUES(?,?) ON DUPLICATE KEY UPDATE data=VALUES(data)")$q="INSERT INTO snb_settings(scope_id,data) VALUES(?,?) ON CONFLICT(scope_id) DO UPDATE SET data=excluded.data"; $s = db()->prepare($q);');
s=s.replace('function input(): array\n{','function input(): array\n{\n    if(array_key_exists("fixture_input",$GLOBALS))return $GLOBALS["fixture_input"];');
fs.writeFileSync(p,s);
NODE
php tests/security-fixture-seed.php "$root"
n=0
check(){
 label=$1;status=$2;needle=$3;forbidden=$4;shift 4
 if ! result=$(php tests/security-cli-request.php "$root" "$@" 2>&1);then printf 'FAIL %s: %s\n' "$label" "$result";exit 1;fi
 if ! printf "%s" "$result" | grep -F "STATUS $status" >/dev/null;then printf 'FAIL %s: %s\n' "$label" "$result";exit 1;fi
 if [ -n "$needle" ] && ! printf "%s" "$result" | grep -F "$needle" >/dev/null;then printf 'FAIL %s: %s\n' "$label" "$result";exit 1;fi
 if [ -n "$forbidden" ] && printf "%s" "$result" | grep -F "$forbidden" >/dev/null;then printf 'FAIL %s: %s\n' "$label" "$result";exit 1;fi
 n=$((n+1));printf 'PASS %s (HTTP %s)\n' "$label" "$status"
}
check "admin A student list scoped" 200 ALFA_STUDENT BETA_STUDENT api.php GET list 1 1 1 absent '{}' 'kind=student'
check "admin A cannot forge header for B" 409 'institución activa cambió' ALFA_STUDENT api.php GET list 1 1 2 absent '{}' 'kind=student'
check "student B cannot read data from tenant A" 403 'Sin acceso' ALFA_STUDENT api.php GET list 3 1 1 absent '{}' 'kind=student'
check "student B sees own tenant" 200 BETA_STUDENT ALFA_STUDENT api.php GET list 3 2 2 absent '{}' 'kind=student'
check "teacher sees only assigned student" 200 ALFA_STUDENT BETA_STUDENT api.php GET list 2 1 1 absent '{}' 'kind=student'
check "teacher sees only own account" 200 TEACHER_A ADMIN_A api.php GET users 2 1 1 absent '{}'
check "teacher cannot edit users" 403 'No tenés permiso' '' api.php POST users 2 1 1 valid '{"id":1,"name":"X","email":"a@example.invalid","roles":["teacher"]}'
check "teacher cannot read role permissions" 403 'No tenés permiso' '' api.php GET permissions 2 1 1 absent '{}'
check "teacher cannot read institutional audit" 403 'No tenés permiso' ALFA_EVENT api.php GET audit_query 2 1 1 absent '{}'
check "admin audit filter cannot cross tenants" 200 ALFA_EVENT BETA_EVENT api.php GET audit_query 1 1 1 absent '{}' 'tenant_id=2'
check "teacher permission explicitly disabled blocks notices" 403 'Sin permiso para enviar notificaciones' '' api.php POST notice_send 2 1 1 valid '{"title":"x","body":"x","all":true}'
check "active session from wrong tab blocked" 409 'institución activa cambió' '' api.php POST users 1 1 0 valid '{}'
check "CSRF both absent rejects via main API" 403 'sesión cambió' '' api.php POST login 0 0 absent no-session '{}'
check "CSRF mismatch rejects via main API" 403 'sesión cambió' '' api.php POST users 1 1 1 wrong '{}'
check "unsupported HTTP method cannot mutate" 405 'Método no permitido' '' api.php PUT users 1 1 1 valid '{}'
check "pending membership has no institutional read" 403 'pendiente de aprobación' ALFA_STUDENT api.php GET list 6 1 1 absent '{}' 'kind=student'
check "revoked session is rejected" 401 'revocada' ALFA_STUDENT api.php GET list 7 1 1 absent '{}' 'kind=student'
check "unauthenticated session denied" 401 'Iniciá sesión' ALFA_STUDENT api.php GET list 0 1 1 absent '{}' 'kind=student'
check "user cannot switch to foreign tenant" 403 'Sin acceso' '' api.php POST select_tenant 1 1 1 valid '{"id":2}'
check "platform only action rejects tenant admin" 403 'Acceso exclusivo del SuperAdmin' '' api.php POST platform_context 1 1 1 valid '{}'
check "file owned in active tenant available" 200 ALFA_FILE BETA_FILE file.php GET file 4 1 absent absent '{}' 'id=301'
check "same shared account cannot read foreign tenant file" 404 'Archivo no encontrado' BETA_FILE file.php GET file 4 1 absent absent '{}' 'id=302'
check "other tenant file missing indistinguishable" 404 'Archivo no encontrado' '' file.php GET file 4 1 absent absent '{}' 'id=999'
check "stale header blocks file access" 409 'institución activa cambió' ALFA_FILE file.php GET file 4 1 2 absent '{}' 'id=301'
check "shared account file accessed only when tenant switched" 200 BETA_FILE ALFA_FILE file.php GET file 4 2 absent absent '{}' 'id=302'
check "admin invalid password rejected without changing roles" 400 'entre 12 y 72 bytes' '' api.php POST users 1 1 1 valid '{"id":2,"name":"TEACHER_A","email":"t@example.invalid","roles":["preceptor"],"password":"short"}'
check "admin cannot modify other tenant user" 404 'Usuario no encontrado' '' api.php POST users 1 1 1 valid '{"id":3,"name":"STUDENT_B","email":"s@example.invalid","roles":["admin"]}'
check "admin cannot reset shared account password across tenants" 403 'cuenta compartida' '' api.php POST users 1 1 1 valid '{"id":4,"name":"SHARED","email":"x@example.invalid","roles":["preceptor"],"password":"TestNewPassword!!"}'
php -r '$p=new PDO("sqlite:".$argv[1]."/fixture.sqlite");$r=$p->query("SELECT roles FROM memberships WHERE tenant_id=1 AND user_id IN(2,4)")->fetchAll(PDO::FETCH_COLUMN);if(count($r)!==2)exit(1);foreach($r as $a)if(json_decode($a,true)!==["teacher"])exit(1);' "$root"
n=$((n+1));echo "PASS rejected updates did not change either role"
check "authorized admin changes a role" 200 '"id":8' '' api.php POST users 1 1 1 valid '{"id":8,"name":"TEACHER_A_2","email":"tt@example.invalid","roles":["preceptor"]}'
php -r '$p=new PDO("sqlite:".$argv[1]."/fixture.sqlite");$r=$p->query("SELECT roles FROM memberships WHERE tenant_id=1 AND user_id=8")->fetchColumn();if(json_decode($r,true)!==["preceptor"]||!$p->query("SELECT id FROM audit WHERE action=\"user.saved\"")->fetchColumn())exit(1);' "$root"
n=$((n+1));echo "PASS authorized role update persisted and audited"
check "authorized admin resets sole-tenant account password" 200 '"id":8' '' api.php POST users 1 1 1 valid '{"id":8,"name":"TEACHER_A_2","email":"tt@example.invalid","roles":["preceptor"],"password":"TestNewPassword!!"}'
check "old session denied following admin reset" 401 'revocada' '' api.php GET users 8 1 1 absent '{}'
check "teacher cannot manage subscription" 403 'No tenés permiso' '' api.php POST mp_subscription_action 2 1 1 valid '{"id":601,"operation":"sync"}'
check "teacher cannot configure cycle" 403 'Acceso exclusivo del SuperAdmin' '' api.php POST billing_cycle 2 1 1 valid '{}'
check "teacher cannot sync remote plan" 403 'Acceso exclusivo del SuperAdmin' '' api.php POST mp_plan_sync 2 1 1 valid '{}'
check "institution admin cannot access platform credentials" 403 'Acceso exclusivo del SuperAdmin' '' api.php GET payment_settings 1 1 1 absent '{}' 'scope=platform'
check "teacher cannot list subscription overview" 403 'No tenés permiso' '' api.php GET subscription_overview 2 1 1 absent '{}'
check "tenant admin cannot see other tenant subscription history" 404 'Institución no encontrada' '' api.php GET subscription_history 1 1 1 absent '{}' 'tenant_id=2'
check "tenant admin cannot act on other tenant contract" 404 'Suscripción no encontrada' '' api.php POST mp_subscription_action 1 1 1 valid '{"id":601,"operation":"sync"}'
check "tenant admin cannot act on same-tenant test contract" 404 'Suscripción no encontrada' '' api.php POST mp_subscription_action 1 1 1 valid '{"id":603,"operation":"sync"}'
check "tenant admin sees only eligible production payment history" 200 '"id":401' '"id":403' api.php GET subscription_history 1 1 1 absent '{}' 'tenant_id=1'
check "SuperAdmin sees platform payment history including test" 200 '"id":403' '"id":402' api.php GET subscription_history 5 0 0 absent '{}' 'scope=platform&tenant_id=1'
check "tenant admin cannot access other tenant payment options" 404 'Pago no encontrado' '' api.php GET payment_options 1 1 1 absent '{}' 'id=402'

check "historical payer now teacher cannot initiate recurring checkout" 404 'Pago no encontrado' '' api.php POST checkout 2 1 1 valid '{"id":401,"environment":"production","recurring_consent":true}'
check "historical payer now teacher cannot submit subscription transfer" 404 'Pago no encontrado' '' api.php POST transfer 2 1 1 valid '{"id":401,"bank_id":1,"file_id":301}'
check "tenant admin cannot view test payment options" 404 'Pago no encontrado' '' api.php GET payment_options 1 1 1 absent '{}' 'id=403'
php -r '$p=new PDO("sqlite:".$argv[1]."/fixture.sqlite");if($p->query("SELECT status FROM payments WHERE id=401")->fetchColumn()!=="pending")exit(1);' "$root"
n=$((n+1));echo "PASS denied recurring operations did not change payment"

printf 'TOTAL %s route/fixture assertions\n' "$n"
