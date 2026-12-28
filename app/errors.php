<?php
/** Respuestas seguras para errores de API y registro privado del detalle técnico. */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$GLOBALS['senubia_error_sent'] = false;
function senubia_server_error(Throwable $error): never
{
    $reference = bin2hex(random_bytes(6));
    error_log('SENUBIA [' . $reference . '] ' . get_class($error) . ': ' . $error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine());
    $GLOBALS['senubia_error_sent'] = true;
    http_response_code(isset($GLOBALS['safe_error']) ? 502 : 500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode([
        'error' => $GLOBALS['safe_error'] ?? 'El servidor no pudo completar la operación. Consultá el registro de errores de PHP con esta referencia: ' . $reference,
        'code' => 'SERVER_ERROR',
        'reference' => $reference,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
set_exception_handler('senubia_server_error');
register_shutdown_function(static function (): void {
    $last = error_get_last();
    if (!$GLOBALS['senubia_error_sent'] && $last && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        senubia_server_error(new ErrorException($last['message'], 0, $last['type'], $last['file'], $last['line']));
    }
});
