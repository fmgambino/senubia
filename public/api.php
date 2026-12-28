<?php
require __DIR__ . "/../app/errors.php";
require __DIR__ . "/../app/bootstrap.php";
if (!file_exists(ROOT . "/storage/installed.lock")) {
    fail("Completá el instalador.", 503);
}
require ROOT . "/app/payments.php";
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
