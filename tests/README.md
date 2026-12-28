# Pruebas para desarrolladores

Estas dependencias **no se requieren para instalar o usar SENUBIA en Hostinger**.

`integration_local.py` prepara una base temporal, inicia una instancia aislada de MariaDB y un servidor PHP de pruebas, ejercita los flujos HTTP y ejecuta `browser.cjs` con Playwright. Requiere Python 3 estándar, MariaDB instalado con sus herramientas de inicialización, PHP con extensiones PDO MySQL/cURL/Fileinfo, Node.js, Playwright y Chromium. No ejecutarlo apuntando a una base de producción.

Variables opcionales:

- `SENUBIA_RUNTIME_PREFIX`: prefijo de instalación de MariaDB, por defecto `/usr`.
- `SENUBIA_PHP_BINARY`: ejecutable PHP.
- `SENUBIA_TEST_PHP_INI`: configuración PHP de pruebas.
- `SENUBIA_CHROMIUM_BINARY`: ejecutable Chromium o Chromium Headless Shell.

El runner utiliza los puertos locales 3307 y 8090 dentro de su entorno de prueba. Inicializa una base nueva en una carpeta temporal y la detiene al terminar. Las cuentas `example.test` y sus contraseñas son exclusivas de esas pruebas y **no se instalan como cuentas del producto**.

Los resultados de la ejecución realizada para esta entrega se encuentran en `docs/RESULTADOS_PRUEBAS.json` y `docs/VERIFICACION.md`.
