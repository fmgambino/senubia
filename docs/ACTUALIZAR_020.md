# Actualizar a SENUBIA 0.2.0

Seguir `LEEME_PRIMERO.txt`. No reinstalar ni reemplazar la base de datos. La ampliación 020 solo crea tablas ausentes para configuraciones, tokens, OAuth, historial de actualizaciones, chat y consumo de IA. Registros deja de estar disponible; sus filas antiguas no se destruyen.

## Estructura compatible con patches

```
senubia/
  app/
  public/           ← directorio público preferido
  database/
  storage/         ← conservar íntegro en actualizaciones
  version.json
  index.php
  .htaccess
```

El actualizador usa estas rutas. No renombrar `public/`. Si Hostinger sirve toda la carpeta mediante `public_html`, conservar esta estructura dentro de ella y las protecciones `.htaccess`; la entrada redirige hacia `/public/`. La URL configurada debe terminar en `/public` en ese caso. En un dominio cuyo DocumentRoot sea `senubia/public`, la URL es la raíz HTTPS. La copia privada de config debe permanecer fuera de cualquier ruta descargable. El hosting debe permitir escribir código para aplicar patches y storage para respaldarlo.

## Configuraciones → Actualizaciones

Solo SuperAdmin puede buscar, previsualizar, aplicar o revertir. Seleccionar un ZIP compatible y validar: muestra versión base/destino, descripción, módulos y hashes. Aplicar requiere la contraseña actual del SuperAdmin. El servidor vuelve a validar, bloquea actualizaciones simultáneas, respalda archivos sustituidos y registra resultado. La pantalla informa etapas y recarga la PWA tras confirmar.

El paquete rechaza rutas fuera del proyecto, archivos ausentes, duplicados, enlaces simbólicos, hashes alterados, tamaños excesivos y versiones base incompatibles. No modifica config, documentos ni contraseñas mediante patches. Los hashes detectan alteraciones; **no certifican al autor**: instalar únicamente código del proveedor de confianza.

Se puede revertir la última actualización aplicada cuando sigue siendo la versión actual. La reversión restaura archivos; no deshace cambios de datos ni migraciones. Respaldar siempre MySQL, config y documentos antes de actualizar. No usar parches con migraciones destructivas. Para una recuperación ante fallo del hosting, restaurar el respaldo externo.

La búsqueda de novedades usa la última publicación de GitHub configurada en Integraciones. No publica ni descarga código automáticamente. El repositorio debe tener releases etiquetadas por versión y un ZIP de patch compatible. Si no está configurado, se informa que la carga manual sigue disponible.

## Crear patches posteriores

Herramienta para el desarrollador, no necesaria en Hostinger:

```
python3 tools/build_patch.py --version 0.2.1 --from-version 0.2.0 --description "Descripción de cambios" --output patch-0.2.1.zip public/assets/parity.js
```

El ZIP lleva `patch.json` y los archivos en sus rutas relativas. El manifiesto declara `version`, `from_versions`, `description`, `modules` y `files` (ruta: SHA-256). El servidor genera version.json al completar. Probar cada patch y su reversión sobre una copia antes de distribuirlo. Este paquete completo de instalación no es un patch: la primera actualización desde 0.1.2 se realiza copiando archivos.

## Integraciones

Google: habilitar OAuth y registrar exactamente la URL de retorno que muestra Integraciones; asociar cada dominio utilizado en Google Cloud. Nuevas cuentas institucionales quedan pendientes de aprobación.
SMTP: configurar servidor, puerto, modo TLS, usuario, contraseña y remitente. El botón de prueba envía solo al usuario conectado. Recuperación entrega un token temporal de un solo uso y revoca sesiones al cambiar la contraseña.
IA: activar conexión externa desde Configuraciones, configurar proveedor/modelo y clave en Integraciones. El usuario decide enviar consultas; no se envían automáticamente legajos ni datos contables. Los cupos que se muestran son límites de SENUBIA, no el saldo comercial del proveedor.
