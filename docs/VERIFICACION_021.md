# Verificación SENUBIA 0.2.1

Fecha: 28/12/2026. PHP 8.2.32, MariaDB 11.8.9 y Chromium Headless 156/Playwright. Copias aisladas, cuentas y documentos sintéticos. No se usaron credenciales ni datos reales del titular.

- Regresión completa de instalación, módulos educativos, recibos, asistencia, cobros, SaaS, migración, perfiles, permisos, chat, CSRF y aislamiento.
- Dashboards de todos los perfiles; intentar elegir un rol ajeno no amplía el acceso.
- Directorio global solo SuperAdmin; directorio institucional y Auditoría limitados a la institución propia aunque se envíe un tenant ajeno.
- Notificaciones globales e institucionales, destinatarios y lectura individual. Leer un aviso no lo marca como leído para otra cuenta.
- Estadísticas denegadas a docente/administrador institucional; contadores y almacenamiento reales, fuente reducida a dominio, heartbeat sin sumar otra vista.
- Navegador: Dashboard, Roles y Perfiles, Notificaciones, filtros de Auditoría y Estadísticas PWA; control de textos ocultos en el lateral contraído y capturas internas de revisión.
- Navegador: carga, validación, contraseña, aplicación y reversión de patch, más calculadora/guía, móvil, footer, Service Worker y fallback offline.
- Distribución real anterior 0.2.0: se repuso su código sobre la copia instalada, se retiraron las tablas nuevas de prueba y se aplicó el ZIP real 0.2.1. Se comprobó la creación aditiva de tablas, uso de los módulos nuevos, conservación de alumnos/config.php y reversión a 0.2.0 sin perder esos datos.
- Sintaxis de PHP/JavaScript, integridad CRC del ZIP y hashes SHA-256 del patch.

El patch incluido es exactamente el usado en la prueba de actualización real. Las pruebas de Apache 0.1.2 quedan como antecedente identificado, no como una prueba de esta entrega completa en Windows. Deben verificarse .htaccess, HTTPS y permisos de escritura en el hosting real. No se probaron OAuth, SMTP, IA ni pagos con cuentas externas reales.

Ver RESULTADOS_PRUEBAS.json para el resumen y hash del patch.
