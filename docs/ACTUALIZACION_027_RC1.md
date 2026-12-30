# SENUBIA 0.2.27-rc1 — instalación, actualización y restauración

Esta es la candidata integral. La etiqueta final **v0.2.27** se reserva hasta verificar credenciales y el entorno de prueba oficial de Mercado Pago.
No se incluyen credenciales, respaldos, datos privados de instituciones ni sesiones.

## Instalación nueva
1. PHP 8.2 o superior, MySQL/MariaDB, extensiones PDO MySQL, cURL, ZIP, OpenSSL y Fileinfo.
2. Extraer el ZIP completo en la carpeta del proyecto. Para XAMPP colocar en htdocs/senubia y abrir /senubia/public/install/. Para Hostinger colocar app, database y storage fuera del directorio público; copiar el contenido de public/ a public_html/ y mantener un enlace public -> public_html si se usará el actualizador interno. No publicar app, database ni storage.
3. Crear una base MySQL vacía dedicada y ejecutar el instalador desde HTTPS. Registrar el SuperAdmin. No usar una base existente para reinstalar.
4. Comprobar permisos privados (storage/config.php 0600), HTTPS y la instalación PWA. El primer acceso aplica las migraciones idempotentes de extensión y de suscripciones.
5. Configurar precios, ciclos 1/3/6/12, credenciales de prueba de Mercado Pago (no las de producción), webhook y facturación en SuperAdmin. No publicar planes sin precio aprobado.

## Actualizar desde 0.2.26
1. Crear respaldo completo de archivos y dump MySQL, ambos privados; verificar SHA256 y lectura del archivo comprimido.
2. SuperAdmin → Sistema → Actualizaciones → cargar el ZIP incremental. Revisar versión de origen, archivos y hash; aplicar con reautenticación.
3. Alternativa Hostinger: extraer el parche en directorio privado, verificar patch.json y sus hashes, copiar los archivos bajo app/ y database/migrations/ al proyecto, public/ a public_html/, version.json al final. Conservar storage/ y config.php.
4. Ejecutar las migraciones mediante el primer acceso API o ejecutar la función mp_subscription_schema() con PHP CLI después de copiar la migración. Es aditiva: no modifica precios existentes ni elimina registros.
5. Comprobar inicio de sesión, dashboard, Calificaciones, Libreta Docente, Integraciones/Suscripciones y auditoría. Verificar que el navegador solicita archivos con ?v=0.2.27-rc1 y que el nuevo Service Worker elimina solo cachés senubia-static anteriores.
6. Cron de conciliación/avisos: ejecutar /usr/bin/php /ruta/proyecto/app/cron/subscriptions-reconcile.php una vez por hora. No inicia cargos ni crea contratos: consulta estados y genera avisos deduplicados.

## Restauración
- Usar Sistema → Actualizaciones → Revertir última versión, cuando la actualización figure como instalada y su respaldo de archivos esté disponible.
- Alternativa: bajo mantenimiento, restaurar del respaldo el conjunto de archivos originales, incluidos los modificados y los que no existían antes, conservando base y storage activos. Restaurar version.json al final y recargar. No borrar tablas nuevas si contienen operaciones que deban conservarse.
- El dump MySQL completo permite recuperar una copia de la base ante desastre. Validarlo primero en una base aislada. Restaurar sobre producción solo con aprobación explícita y teniendo en cuenta modificaciones posteriores al respaldo; evita pérdida silenciosa de datos.
- Los secretos se mantienen en configuración privada y cifrados en base. Nunca publicar backups ni subirlos a GitHub.

## Mercado Pago
Consultá docs/BILLING_v027.md. La API de Suscripciones requiere habilitación y credenciales oficiales de cada entorno, así como el consentimiento del titular en checkout. No se verificó un cobro real y no se habilita Mercado Pago sin una validación de solo lectura exitosa. Transferencias permanecen disponibles.
