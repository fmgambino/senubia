<?php
require __DIR__ . "/../app/errors.php";
require __DIR__ . "/../app/bootstrap.php";
if (!file_exists(ROOT . "/storage/installed.lock")) {
    fail("Completá el instalador.", 503);
}
require ROOT . "/app/extension.php";
extension_schema();
require ROOT . "/app/payments.php";
$HOST_PORTAL = host_slug();
$action = $_GET["action"] ?? "session";
$method = $_SERVER["REQUEST_METHOD"] ?? "";
if (!is_string($action) || !preg_match('/\A[a-z_][a-z0-9_]{0,79}\z/D', $action)) {
    fail("Operación no disponible.", 404);
}
if (!in_array($method, ["GET", "POST"], true)) {
    header("Allow: GET, POST");
    fail("Método no permitido.", 405);
}
if ($method !== "GET" && $action !== "webhook") {
    csrf();
}

require ROOT . "/app/auth_extra.php";
// Institution applications are public and rate-limited; CUE import remains SuperAdmin-only.
require ROOT . "/app/routes/institutions.php";
require ROOT . "/app/routes/auth.php";
require ROOT . "/app/routes/workspace.php";
require ROOT . "/app/routes/system.php";
require ROOT . "/app/updater.php";
require ROOT . "/app/routes/chat.php";
require ROOT . "/app/routes/assistant.php";
require ROOT . "/app/routes/platform.php";
require ROOT . "/app/routes/demo.php";
require ROOT . "/app/routes/users.php";
require ROOT . "/app/routes/migration.php";
require ROOT . "/app/routes/academic.php";
require ROOT . "/app/routes/grade_matrix028.php";
require ROOT . "/app/routes/resources.php";
require ROOT . "/app/routes/payroll.php";
require ROOT . "/app/routes/billing.php";
require ROOT . "/app/routes/attendance.php";
fail("Operación no disponible.", 404);
