<?php
require __DIR__ . "/../app/bootstrap.php";
if (!file_exists(ROOT . "/storage/installed.lock")) {
    fail("Completá el instalador.", 503);
}
require ROOT . "/app/payments.php";
set_exception_handler(function (Throwable $e) {
    if (isset($GLOBALS["safe_error"])) {
        fail($GLOBALS["safe_error"]);
    }
    error_log("SENUBIA " . get_class($e) . ": " . $e->getMessage());
    fail(
        "No se pudo completar la operación. Revisá los datos o el registro del servidor.",
        500,
    );
});
$HOST_PORTAL = host_slug();
$action = $_GET["action"] ?? "session";
$method = $_SERVER["REQUEST_METHOD"];
if ($method !== "GET" && $action !== "webhook") {
    csrf();
}

require ROOT . "/app/routes/auth.php";
require ROOT . "/app/routes/platform.php";
require ROOT . "/app/routes/users.php";
require ROOT . "/app/routes/migration.php";
require ROOT . "/app/routes/resources.php";
require ROOT . "/app/routes/payroll.php";
require ROOT . "/app/routes/billing.php";
require ROOT . "/app/routes/attendance.php";
fail("Operación no disponible.", 404);
