<?php
declare(strict_types=1);
date_default_timezone_set("America/Argentina/Tucuman");
ini_set("display_errors", "0");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: same-origin");
header("X-Frame-Options: DENY");
header(
    "Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; font-src 'self' data:; script-src 'self'; connect-src 'self'; frame-src 'self' blob:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
);
header("Cache-Control: no-store");
ini_set("session.use_strict_mode", "1");
ini_set("session.use_only_cookies", "1");
session_name("SENUBIASESSID");
session_set_cookie_params([
    "lifetime" => 0,
    "path" => "/",
    "secure" => !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off",
    "httponly" => true,
    "samesite" => "Lax",
]);
session_start();
const ROOT = __DIR__ . "/..";
const ROLES = [
    "admin" => "Administrador institucional",
    "director" => "Directivo",
    "secretary" => "Secretaría",
    "accountant" => "Contable",
    "hr" => "Personal y Haberes",
    "teacher" => "Docente",
    "preceptor" => "Preceptor",
    "student" => "Alumno",
    "guardian" => "Responsable familiar",
    "staff" => "Personal no docente",
];
function fail(string $message, int $status = 400): never
{
    if (!empty($GLOBALS["migration_validation"])) {
        throw new RuntimeException($message, $status);
    }
    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["error" => $message], JSON_UNESCAPED_UNICODE);
    exit();
}
function reply(mixed $data): never
{
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
    );
    exit();
}
function config(): array
{
    static $c;
    return $c ??= require ROOT . "/storage/config.php";
}
function db(): PDO
{
    static $p;
    if (!$p) {
        $c = config();
        $p = new PDO(
            "mysql:host=" .
                $c["db_host"] .
                ";port=" .
                $c["db_port"] .
                ";dbname=" .
                $c["db_name"] .
                ";charset=utf8mb4",
            $c["db_user"],
            $c["db_password"],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );
    }
    return $p;
}
function sql(string $q, array $params = []): PDOStatement
{
    $s = db()->prepare($q);
    $s->execute($params);
    return $s;
}
function json(mixed $v): string
{
    return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
function input(): array
{
    static $b;
    if ($b === null) {
        $raw = file_get_contents("php://input");
        $b = $raw ? json_decode($raw, true) : [];
        if (!is_array($b)) {
            fail("Solicitud JSON inválida.");
        }
    }
    return $b;
}
// A missing token on both sides must never validate.
function csrf(): void
{
    $expected = $_SESSION["csrf"] ?? null;
    $received = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? null;
    if (!is_string($expected) || !is_string($received) ||
        !preg_match('/\A[a-f0-9]{64}\z/D', $expected) ||
        !hash_equals($expected, $received)) {
        fail("La sesión cambió. Recargá la página.", 403);
    }
}
// New clients send 0 for the platform, and the exact tenant id otherwise.
// Legacy clients may omit the header; server-side authorization remains mandatory.
function assert_tenant_request(): void
{
    if (!array_key_exists("HTTP_X_TENANT_ID", $_SERVER)) return;
    $value = $_SERVER["HTTP_X_TENANT_ID"];
    if ($value === "") return;
    if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D', $value) ||
        $value !== (string)(int)($_SESSION["tenant_id"] ?? 0)) {
        fail("La institución activa cambió en otra pestaña. Recargá antes de continuar.",409);
    }
}
// PASSWORD_DEFAULT is currently bcrypt. Prevent its 72-byte silent truncation.
function valid_new_password(mixed $password): bool
{
    return is_string($password) && strlen($password) >= 12 && strlen($password) <= 72 &&
        !str_contains($password, "\0");
}
function user(): array
{
    static $u;
    if (!$u) {
        if (empty($_SESSION["uid"])) {
            fail("Iniciá sesión.", 401);
        }
        if (time() - ($_SESSION["last_seen"] ?? 0) > (int)($_SESSION["session_seconds"] ?? 7200)) {
            session_destroy();
            fail("Sesión vencida.", 401);
        }
        $_SESSION["last_seen"] = time();
        $u = sql(
            "SELECT id,name,email,superadmin,active FROM users WHERE id=?",
            [$_SESSION["uid"]],
        )->fetch();
        if (!$u || !$u["active"]) {
            fail("Usuario inactivo.", 403);
        }
    }
    if(function_exists("setting")){ $revoked=setting("session-revoked:".$u["id"]);if(!empty($revoked['epoch'])&&!hash_equals($revoked['epoch'],(string)($_SESSION['auth_epoch']??'')))fail("La sesión fue revocada. Ingresá nuevamente.",401);}
    return $u;
}
function tid(): int
{
    static $checked=[];
    user();
    $t = (int) ($_SESSION["tenant_id"] ?? 0);
    if (!$t) {
        fail("Seleccioná una institución.", 409);
    }
    $key=$t.":".user()["id"];if(isset($checked[$key]))return $t;
    $tenant = sql("SELECT active FROM tenants WHERE id=?", [$t])->fetch();
    if (!$tenant || !$tenant["active"]) {
        fail("Institución deshabilitada.", 403);
    }
    if (
        !user()["superadmin"] &&
        !sql("SELECT 1 FROM memberships WHERE tenant_id=? AND user_id=?", [
            $t,
            user()["id"],
        ])->fetch()
    ) {
        fail("Sin acceso a esta institución.", 403);
    }
    if(function_exists("membership_pending")&&membership_pending($t,(int)user()["id"]))fail("Cuenta pendiente de aprobación o suspendida.",403);
    $checked[$key]=true;
    return $t;
}
function roles(): array
{
    if (user()["superadmin"]) {
        return [
            "admin",
            "director",
            "secretary",
            "accountant",
            "hr",
            "teacher",
            "preceptor",
        ];
    }
    $r = sql("SELECT roles FROM memberships WHERE tenant_id=? AND user_id=?", [
        tid(),
        user()["id"],
    ])->fetchColumn();
    return $r ? json_decode($r, true) : [];
}
function has(array $r): bool
{
    return (bool) array_intersect(roles(), $r);
}
function permit(array $r): void
{
    if (!has($r)) {
        fail("No tenés permiso para esta operación.", 403);
    }
}
function super(): void
{
    if (!user()["superadmin"]) {
        fail("Acceso exclusivo del SuperAdmin.", 403);
    }
}
function audit(string $a, array $d = [], ?int $t = null): void
{
    sql("INSERT INTO audit(tenant_id,user_id,action,detail) VALUES(?,?,?,?)", [
        $t ?? (int) ($_SESSION["tenant_id"] ?? 0),
        user()["id"],
        $a,
        json($d),
    ]);
    if(function_exists('notify_superadmins'))notify_superadmins($a,(int)user()['id'],$t??(int)($_SESSION['tenant_id']??0));
}
function is_demo_tenant(): bool
{
    $t=tid();return (bool)sql("SELECT id FROM tenants WHERE id=? AND slug='senubia-demo' AND active=1",[$t])->fetchColumn()&&!empty(setting("demo:".$t)["created"]);
}
function active_subscription(): bool
{
    return user()["superadmin"] ||
        (bool) sql(
            "SELECT 1 FROM subscriptions WHERE tenant_id=? AND status='active' AND starts_on<=CURDATE() AND ends_on>=CURDATE()",
            [tid()],
        )->fetchColumn();
}
function writable(bool $demoAcademic=false): void
{
    if (!active_subscription() && !($demoAcademic && is_demo_tenant())) {
        fail(
            "Suscripción pendiente o vencida. Administración puede renovarla desde Mi suscripción.",
            402,
        );
    }
}
function resource(int $id, ?string $kind = null): array
{
    $r = sql("SELECT * FROM resources WHERE tenant_id=? AND id=?", [
        tid(),
        $id,
    ])->fetch();
    if (!$r || ($kind && $r["kind"] !== $kind)) {
        fail("Registro no encontrado.", 404);
    }
    $r["data"] = json_decode($r["data"], true);
    return $r;
}
function own_student(int $id): bool
{
    $r = resource($id, "student")["data"];
    return (int) ($r["guardian_id"] ?? 0) === (int) user()["id"] ||
        (int) ($r["secondary_guardian_id"] ?? 0) === (int) user()["id"] ||
        (int) ($r["user_id"] ?? 0) === (int) user()["id"];
}
function course_access(int $id): bool
{
    $c = resource($id, "course")["data"];
    if (has(["admin", "director", "secretary", "preceptor"])) {
        return true;
    }
    if (
        has(["teacher"]) &&
        (int) ($c["teacher_id"] ?? 0) === (int) user()["id"]
    ) {
        return true;
    }
    $rows = sql(
        "SELECT data FROM resources WHERE tenant_id=? AND kind='enrollment'",
        [tid()],
    )->fetchAll();
    foreach ($rows as $row) {
        $d = json_decode($row["data"], true);
        if (
            (int) $d["course_id"] === $id &&
            $d["status"] !== "Retirado" &&
            own_student((int) $d["student_id"])
        ) {
            return true;
        }
    }
    return false;
}
function can_read(array $r): bool
{
    if(!module_permission($r["kind"],"read"))return false;
    $d = $r["data"];
    $k = $r["kind"];
    if (has(["admin"])) {
        return true;
    }
    if (
        in_array(
            $k,
            ["student", "enrollment", "grade", "student_attendance", "conduct"],
            true,
        )
    ) {
        if (has(["director", "secretary", "preceptor"])) {
            return true;
        }
        if (has(["teacher"])) {
            if ($k === "student") {
                foreach (
                    sql(
                        "SELECT id,data FROM resources WHERE tenant_id=? AND kind='enrollment'",
                        [tid()],
                    )->fetchAll()
                    as $x
                ) {
                    $x = json_decode($x["data"], true);
                    if (
                        (int) $x["student_id"] === (int) $r["id"] &&
                        course_access((int) $x["course_id"])
                    ) {
                        return true;
                    }
                }
                return false;
            }
            if (
                isset($d["course_id"]) &&
                course_access((int) $d["course_id"])
            ) {
                return true;
            }
        }
        return own_student(
            (int) ($k === "student" ? $r["id"] : $d["student_id"] ?? 0),
        ) &&
            ($k !== "grade" || !empty($d["published"]));
    }
    if ($k === "course") {
        return course_access((int) $r["id"]);
    }
    if (in_array($k, ["lesson", "live", "task", "question", "forum"], true)) {
        return course_access((int) $d["course_id"]) &&
            ($k === "question"
                ? has(["teacher", "director"])
                : has(["teacher", "director"]) ||
                    $k === "forum" ||
                    !empty($d["published"]));
    }
    if ($k === "submission") {
        return (int) $r["created_by"] === (int) user()["id"] ||
            (has(["teacher", "director"]) &&
                course_access(
                    (int) resource((int) $d["task_id"], "task")["data"][
                        "course_id"
                    ],
                ));
    }
    if ($k === "progress") {
        return (int) $r["created_by"] === (int) user()["id"] ||
            has(["director"]) ||
            (has(["teacher"]) &&
                course_access(
                    (int) resource((int) $d["lesson_id"], "lesson")["data"][
                        "course_id"
                    ],
                ));
    }
    if ($k === "fee") {
        return has(["accountant"]) || own_student((int) $d["student_id"]);
    }
    if (in_array($k, ["expense", "record"], true)) {
        return has(
            $k === "record" ? ["accountant", "secretary"] : ["accountant"],
        );
    }
    if (in_array($k, ["staff", "leave", "punch", "payslip"], true)) {
        return has(["hr"]) ||
            ($k === "payslip" && has(["accountant"])) ||
            ((int) $d["user_id"] === (int) user()["id"] &&
                ($k !== "payslip" || !empty($d["published"])));
    }
    if ($k === "clock") {
        return has(["hr"]);
    }
    if ($k === "notice") {
        if (isset($d["recipient_ids"])) {
            return in_array(
                (int) user()["id"],
                array_map("intval", $d["recipient_ids"]),
                true,
            ) || has(["director"]);
        }
        if (empty($d["published"])) {
            return has(["director", "secretary"]) ||
                (int) $r["created_by"] === (int) user()["id"];
        }
        if (!empty($d["course_id"]) && !course_access((int) $d["course_id"])) {
            return false;
        }
        return $d["target"] === "Todos" ||
            has(["director", "secretary"]) ||
            ($d["target"] === "Docentes" && has(["teacher"])) ||
            ($d["target"] === "Alumnos" && has(["student"])) ||
            ($d["target"] === "Familias" && has(["guardian"])) ||
            ($d["target"] === "Personal" &&
                has(["hr", "staff", "teacher", "accountant", "preceptor"]));
    }
    if(in_array($k,['inventory','maintenance','institution_document'],true))return has(modules()[$k]['roles']);
    return $k === "event";
}
function modules(): array
{
    static $m;
    return $m ??= require __DIR__ . "/modules.php";
}
function allowed_write(string $k, array $d, ?array $old = null): void
{
    if (!isset(modules()[$k])) {
        fail("Módulo inválido.");
    }
    permit(modules()[$k]["roles"]);
    if(!module_permission($k,"write"))fail("Escritura deshabilitada por el administrador.",403);
    if ($k === "grade" && !has(["admin","secretary"])) {
        $assigned = (int)(resource((int)$d["course_id"],"course")["data"]["teacher_id"]??0);
        if (!has(["teacher"]) || $assigned !== (int)user()["id"]) fail("Solo podés calificar tus materias asignadas.",403);
    }
    if ($k === "grade") grade_assert_write($d,$old);
    if (has(["admin"])) {
        return;
    }
    if (
        has(["teacher"]) &&
        !has(["secretary", "preceptor", "director", "hr", "accountant"])
    ) {
        if (
            in_array(
                $k,
                [
                    "grade",
                    "student_attendance",
                    "lesson",
                    "live",
                    "task",
                    "question",
                    "forum",
                    "notice",
                ],
                true,
            )
        ) {
            if (
                empty($d["course_id"]) ||
                !course_access((int) $d["course_id"]) ||
                (int) (resource((int) $d["course_id"], "course")["data"][
                    "teacher_id"
                ] ?? 0) !== (int) user()["id"]
            ) {
                fail("Curso fuera de tu asignación.", 403);
            }
        }
    }
    if ($k === "submission") {
        $task = resource((int) $d["task_id"], "task");
        if (!can_read($task)) {
            fail("Sin acceso a la tarea.", 403);
        }
        if (has(["student"]) && !has(["teacher"])) {
            if ($old && (int) $old["created_by"] !== (int) user()["id"]) {
                fail("Entrega ajena.", 403);
            }
            if (
                !empty($task["data"]["due"]) &&
                strtotime($task["data"]["due"]) < time()
            ) {
                fail("El plazo de entrega finalizó.");
            }
            if (
                ($d["grade"] ?? "") !== ($old["data"]["grade"] ?? "") ||
                ($d["feedback"] ?? "") !== ($old["data"]["feedback"] ?? "")
            ) {
                fail("Solo el docente puede calificar.", 403);
            }
        } elseif (
            !has(["teacher"]) ||
            !course_access((int) $task["data"]["course_id"])
        ) {
            fail("Sin permiso para calificar.", 403);
        }
    }
    if ($k === "progress") {
        if ($old && (int) $old["created_by"] !== (int) user()["id"]) {
            fail("Progreso ajeno.", 403);
        }
        if (!can_read(resource((int) $d["lesson_id"], "lesson"))) {
            fail("Sin acceso a la lección.", 403);
        }
    }
    if ($k === "forum" && !course_access((int) $d["course_id"])) {
        fail("Sin acceso al curso.", 403);
    }
    if (
        $k === "forum" &&
        $old &&
        (int) $old["created_by"] !== (int) user()["id"] &&
        !has(["teacher"])
    ) {
        fail("Mensaje ajeno.", 403);
    }
}
function validate(string $k, array $data): array
{
    if ($k === 'grade') {
        $cat = grade_category($data);
        $data['category'] = $cat === 'Actitudes' ? 'Aptitudes' : $cat;
        try { $valid = snb027_grade_value($data['grade'] ?? null); }
        catch (InvalidArgumentException $e) { fail($e->getMessage(), 422); }
        if ($valid === null) fail('Para eliminar una nota, usá la operación de calificaciones.', 422);
        $data['grade'] = $valid;
    }
    $out = [];
    foreach (modules()[$k]["fields"] as $key => $spec) {
        $p = explode("|", $spec);
        $type = $p[1] ?? "textline";
        $v = $data[$key] ?? "";
        if ($type === "bool") {
            $out[$key] = !empty($v);
            continue;
        }
        if (is_array($v) || is_object($v)) {
            fail("Campo inválido: " . $p[0]);
        }
        $v = trim((string) $v);
        if (in_array("required", $p, true) && $v === "") {
            fail("Completá: " . $p[0]);
        }
        if (strlen($v) > 20000) {
            fail("Texto demasiado largo.");
        }
        if (
            $v !== "" &&
            str_starts_with($type, "select:") &&
            !in_array($v, explode(",", substr($type, 7)), true)
        ) {
            fail("Opción inválida: " . $p[0]);
        }
        if ($v !== "" && $type === "money") {
            if (!is_numeric($v) || (float) $v < 0 || (float) $v > 9999999999) {
                fail("Importe inválido.");
            }
            $v = number_format((float) $v, 2, ".", "");
        }
        if (
            $v !== "" &&
            $type === "date" &&
            (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ||
                date("Y-m-d", strtotime($v)) !== $v)
        ) {
            fail("Fecha inválida.");
        }
        if (
            $v !== "" &&
            $type === "datetime-local" &&
            !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v)
        ) {
            fail("Fecha y hora inválidas.");
        }
        if (
            $v !== "" &&
            $type === "time" &&
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $v)
        ) {
            fail("Hora inválida.");
        }
        if (
            $v !== "" &&
            $type === "url" &&
            (!filter_var($v, FILTER_VALIDATE_URL) ||
                parse_url($v, PHP_URL_SCHEME) !== "https")
        ) {
            fail("El enlace debe ser HTTPS.");
        }
        if (
            $v !== "" &&
            $type === "user" &&
            !sql("SELECT 1 FROM memberships WHERE tenant_id=? AND user_id=?", [
                tid(),
                $v,
            ])->fetch()
        ) {
            fail("Usuario fuera de la institución.");
        }
        if ($v !== "" && isset(modules()[$type])) {
            resource((int) $v, $type);
        }
        if ($v !== "" && $type === "file") {
            $f = sql("SELECT * FROM files WHERE id=? AND tenant_id=?", [
                $v,
                tid(),
            ])->fetch();
            if (
                !$f ||
                ((int) $f["user_id"] !== (int) user()["id"] &&
                    !has(["admin", "hr", "accountant"]))
            ) {
                fail("Adjunto no válido.");
            }
            if ($k === "payslip" && $f["mime"] !== "application/pdf") {
                fail("El recibo debe ser PDF.");
            }
        }
        $out[$key] = $v;
    }
    if (
        in_array($k, ["grade", "student_attendance"], true) &&
        !sql(
            "SELECT 1 FROM resources WHERE tenant_id=? AND kind='enrollment' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.student_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.course_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.status'))<>'Retirado'",
            [tid(), $out["student_id"], $out["course_id"]],
        )->fetch()
    ) {
        fail("El alumno no está inscripto en este curso.");
    }
    if($k==="student") $out=academic_validate_student($out);
    if($k==="grade") $out=grade_normalize($out);
    return $out;
}
function student_count(int $t): int
{
    return (int) sql(
        "SELECT COUNT(*) FROM resources WHERE tenant_id=? AND kind='student' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.active'))='true'",
        [$t],
    )->fetchColumn();
}
function quota(?int $maximum = null): void
{
    $sub = sql(
        "SELECT p.max_students FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.tenant_id=?",
        [tid()],
    )->fetch();
    if (!$sub && is_demo_tenant()) {
        if(student_count(tid())>=150)fail("La institución DEMO admite hasta 150 alumnos activos.",409);
        return;
    }
    if (!$sub) {
        fail("Asigná un plan antes de agregar alumnos.", 402);
    }
    $max = $maximum ?? $sub["max_students"];
    if ($max !== null && student_count(tid()) >= (int) $max) {
        fail("Alcanzaste el cupo de alumnos activos. Ampliá el plan.", 409);
    }
}
function seal(string $s): string
{
    if ($s === "") {
        return "";
    }
    $iv = random_bytes(12);
    $tag = "";
    $ct = openssl_encrypt(
        $s,
        "aes-256-gcm",
        base64_decode(config()["key"]),
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
    );
    if ($ct === false) {
        throw new RuntimeException("Cifrado fallido.");
    }
    return base64_encode($iv . $tag . $ct);
}
function unseal(?string $s): string
{
    if (!$s) {
        return "";
    }
    $b = base64_decode($s, true);
    if ($b === false) {
        throw new RuntimeException("Credencial inválida.");
    }
    $p = openssl_decrypt(
        substr($b, 28),
        "aes-256-gcm",
        base64_decode(config()["key"]),
        OPENSSL_RAW_DATA,
        substr($b, 0, 12),
        substr($b, 12, 16),
    );
    if ($p === false) {
        throw new RuntimeException("Credencial inválida.");
    }
    return $p;
}
function owner(): int
{
    if (($_GET["scope"] ?? "") === "platform") {
        super();
        return 0;
    }
    permit(["admin", "accountant"]);
    return tid();
}
function api_mp(
    string $method,
    string $path,
    string $token,
    ?array $body = null,
    string $idempotency = "",
): array {
    $c = curl_init("https://api.mercadopago.com" . $path);
    $h = ["Authorization: Bearer " . $token, "Content-Type: application/json"];
    if ($idempotency) {
        $h[] = "X-Idempotency-Key: " . $idempotency;
    }
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $h,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if ($body !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, json($body));
    }
    $raw = curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
    $errno = curl_errno($c);
    curl_close($c);
    if ($raw === false || $code < 200 || $code >= 300) {
        // No registrar cuerpo, URL, encabezados ni credenciales.
        error_log("SENUBIA Mercado Pago: HTTP " . $code . "; curl " . $errno);
        throw new RuntimeException(
            "Mercado Pago no confirmó la operación. Revisá credenciales y volvé a intentar.",
            $code,
        );
    }
    $result = json_decode($raw, true);
    if (!is_array($result)) {
        throw new RuntimeException("Respuesta inválida de Mercado Pago.");
    }
    return $result;
}

function notify_users(array $ids, string $title, string $body): void
{
    $ids = array_values(array_unique(array_map("intval", $ids)));
    if (!$ids) {
        return;
    }
    sql(
        "INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,'notice',?,?)",
        [
            tid(),
            json([
                "title" => $title,
                "body" => $body,
                "target" => "Personal",
                "course_id" => "",
                "published" => true,
                "recipient_ids" => $ids,
            ]),
            user()["id"],
        ],
    );
}
function payroll_admins(): array
{
    $ids = [];
    foreach (
        sql("SELECT user_id,roles FROM memberships WHERE tenant_id=?", [
            tid(),
        ])->fetchAll()
        as $m
    ) {
        if (
            array_intersect(json_decode($m["roles"], true), [
                "admin",
                "hr",
                "accountant",
            ])
        ) {
            $ids[] = (int) $m["user_id"];
        }
    }
    return $ids;
}

/** Resuelve exclusivamente el dominio configurado o un subdominio institucional válido. */
function host_slug(): string
{
    $root = strtolower((string) parse_url(config()["base_url"], PHP_URL_HOST));
    $host = strtolower(
        (string) parse_url(
            "http://" . ($_SERVER["HTTP_HOST"] ?? $root),
            PHP_URL_HOST,
        ),
    );
    if ($host === $root || in_array($host, config()["platform_aliases"] ?? [], true)) {
        return "";
    }
    $suffix = "." . $root;
    if (!str_ends_with($host, $suffix)) {
        fail("Dominio no autorizado para esta instalación.", 421);
    }
    $slug = substr($host, 0, -strlen($suffix));
    if (
        !preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/', $slug) ||
        !sql("SELECT id FROM tenants WHERE slug=? AND active=1", [
            $slug,
        ])->fetch()
    ) {
        fail("Institución no encontrada.", 404);
    }
    return $slug;
}
function public_base(): string
{
    $c = config();
    $slug = host_slug();
    $u = parse_url($c["base_url"]);
    return $u["scheme"] .
        "://" .
        ($slug ? $slug . "." : "") .
        $u["host"] .
        (isset($u["port"]) ? ":" . $u["port"] : "") .
        rtrim($u["path"] ?? "", "/") .
        "/";
}
