<?php
if (!file_exists(__DIR__ . "/../storage/installed.lock")) {
    header("Location: ./install/");
    exit();
}
require __DIR__ . "/../app/bootstrap.php";
require ROOT . "/app/extension.php";
extension_schema();
try{record_visit('acceso',(string)($_SERVER['HTTP_REFERER']??''));}catch(Throwable $e){error_log('SENUBIA: visita no registrada');}
$portal = host_slug() ?: trim((string) ($_GET["institution"] ?? ""));
if ($portal !== "" && !preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/', $portal)) {
    $portal = "";
}
$base = public_base();
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#075d91"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><base href="<?= htmlspecialchars(
    $base,
    ENT_QUOTES,
    "UTF-8",
) ?>"><title>SENUBIA · Gestión Educativa</title><link rel="manifest" href="./manifest.php"><link rel="icon" href="./icon.svg"><link rel="apple-touch-icon" href="./icon-192.png"><link rel="stylesheet" href="./assets/sitra.css?v=<?=urlencode(app_version())?>"><link rel="stylesheet" href="./assets/senubia.css?v=<?=urlencode(app_version())?>"><script src="./pwa.js?v=<?=urlencode(app_version())?>" defer></script><script src="./assets/app.js?v=<?=urlencode(app_version())?>" defer></script><script src="./assets/parity.js?v=<?=urlencode(app_version())?>" defer></script><script src="./assets/workspace.js?v=<?=urlencode(app_version())?>" defer></script><script src="./assets/academic.js?v=<?=urlencode(app_version())?>" defer></script></head>
<body data-portal="<?= htmlspecialchars(
    $portal,
    ENT_QUOTES,
    "UTF-8",
) ?>"><div id="root"><section class="boot"><img src="icon-192.png" width="72" height="72" alt="SENUBIA"><h1>SENUBIA</h1><p>Preparando tu espacio de trabajo…</p></section></div><dialog id="modal"><h2 id="modalTitle"></h2><div id="modalBody"></div><div class="actions"><button id="modalCancel" class="secondary">Cerrar</button><button id="modalOK" class="primary">Guardar</button></div></dialog><dialog id="install-dialog"><div class="install-panel"><h2>Instalá SENUBIA</h2><p>Acceso directo desde tu dispositivo. La consulta y los cambios de datos requieren conexión en esta versión.</p><div class="install-actions"><button id="install-now" class="primary">Instalar ahora</button><button id="install-later">En otro momento</button><button id="install-never" class="link">No molestar</button></div><p id="install-help" hidden></p></div></dialog><div id="toast" role="status" aria-live="polite"></div></body></html>
