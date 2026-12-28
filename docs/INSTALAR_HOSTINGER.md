# SENUBIA 0.2.0 en Hostinger

1. Guardar un respaldo completo si ya hay una instalación. No reinstalarla.
2. PHP 8.2 o superior, PDO MySQL, cURL, OpenSSL, Fileinfo y ZIP. Activar HTTPS.
3. Crear base MySQL vacía y usuario exclusivo desde hPanel para una instalación nueva.
4. Copiar el proyecto conservando app/, public/, database/, storage/ y version.json. Preferir DocumentRoot en public/. Si el hosting impone public_html, colocar el proyecto completo allí; index.php redirigirá a public/ y las carpetas privadas conservan .htaccess. No renombrar public/ porque los patches usan su ruta.
5. Abrir la URL pública: el instalador pide storage/setup.key, credenciales MySQL, URL final (incluye /public si corresponde), nombre/correo y contraseña de SuperAdmin. En Hostinger usar la contraseña real de MySQL.
6. Tras instalar, comprobar que las rutas storage/config.php, storage/setup.key, app/bootstrap.php y database/schema.sql no se pueden descargar: deben devolver 403. Retirar public/install/ tras instalar.
7. Crear instituciones, administradores, planes y suscripciones. Configurar cobros de plataforma por separado de los cobros institucionales.
8. Configurar Google/SMTP/IA y probar con cuentas propias. Ver ACTUALIZAR_020.md para patches y mantenimiento.

Para una instalación existente, conservar config.php, installed.lock, documentos y base; copiar solamente código y migraciones nuevas. No volver a ejecutar schema.sql.

Subdominios: configurar DNS y HTTPS para cada host y servir la misma aplicación. El código institucional resuelve sanmiguel.senubia.com.ar; también se admite la ruta institucional. La aplicación no modifica DNS ni emite certificados.
