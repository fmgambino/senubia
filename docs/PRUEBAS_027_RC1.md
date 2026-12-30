# Informe verificable de pruebas — SENUBIA 0.2.27-rc1
Fecha: 30/12/2026 (UTC). Entorno Hostinger, PHP 8.3.38, MariaDB/MySQL, Node 24.24.0.

No se usaron registros reales de alumnos. Se creó una base QA independiente con datos ficticios, y los tests contra la API se realizaron mediante php-cgi (la prueba con servidor php -S no aceptó conexiones, por lo que se usó el punto de entrada real CGI).

## Resultados
- Sintaxis: 44 archivos PHP y 6 JavaScript, todos aprobados.
- Motor académico: 58 aserciones PHP (casos obligatorios), 19 JS (validación y vista).
- Integración real académico/MySQL: cálculo 4,90 → recuperación 4 = 5 → recuperación 8 = 8; borrado por cero 4,90, promedio 7/8/10 = 8,33; editar, mover y borrar por ID/rev; ventana abierta/cerrada; rechazo de 11; aislamiento 404; revisión 409; permiso alumno 403; auditoría.
- Importación actual CSV y XLSX mediante PHP CGI: 40 comprobaciones, incluido decimal con coma, vacío, cero, vista previa y revisión concurrente.
- Seguridad: 17 unitarias + 48 rutas con fixture SQLite aislado + 12 frontend/SW; adicionalmente flujos reales CGI/MySQL de login, permisos e instituciones y revocación de sesiones por edición transaccional.
- Facturación: 55 aserciones PHP de contrato/importe/ciclo/firma/fechas y pruebas reales CGI/MySQL con los cuatro ciclos, descuentos, claves idempotentes, consentimiento, bloqueo sin credenciales, permiso, aislamiento, carga multipart de comprobante ficticio, revisión/autorización de transferencia y rechazo de webhook sin firma. Adicionalmente 21 pruebas SQL reales sobre tablas temporales, con 27 llamadas simuladas al proveedor (0 HTTP): autorización sin pago no activa; aprobación, rechazo, renovación, devolución, firma, evento duplicado idempotente, reintento, prueba sin revenue y alertas de transferencia deduplicadas. Cero cobros.
- PWA: 5 bloques de pruebas del Service Worker, precache y actualización, cachés obsoletas, exclusión de API, navegación network-first con fallback.

## Límites
- No existen credenciales de Mercado Pago guardadas en producción. El portal de desarrolladores exige autenticación. Los casos aprobados/rechazados de proveedor son fixtures sin cobros; no certifican funcionamiento en cuenta real. Se requiere una aplicación oficial de Suscripciones con test seller, test buyer, tokens distintos y secreto webhooks.
- Las pruebas de responsive son de código y controles JavaScript; no certifican cada dispositivo físico.
- El retorno del navegador no activa una suscripción. No se declara la versión final v0.2.27 mientras falte prueba oficial.
