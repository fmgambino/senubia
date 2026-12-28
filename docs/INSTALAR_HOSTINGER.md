# Instalación paso a paso en Hostinger

## 1. Preparar dominio y PHP

En hPanel elegí el sitio o creá un subdominio para SENUBIA. Activá su certificado SSL y utilizá su dirección HTTPS definitiva. Los nombres de menús de hPanel pueden variar según el plan.

En la configuración PHP seleccioná 8.2 o superior. Comprobá PDO MySQL, OpenSSL, cURL, Fileinfo y sesiones. Configurá `upload_max_filesize` a 10M y `post_max_size` a 12M o superior si querés adjuntos de hasta 10 MB. No es necesario instalar Node.js, Python o Composer.

## 2. Crear base de datos

En la administración de bases de datos de hPanel creá una base **vacía y exclusiva** para SENUBIA y un usuario con permisos sobre esa base. Guardá el nombre completo, usuario, contraseña, servidor y puerto. Hostinger puede anteponer un prefijo a nombres de usuarios y bases: copiá el nombre completo. No uses la base de WordPress ni la de otro sistema.

## 3. Subir las carpetas

Abrí el Administrador de archivos de Hostinger en el directorio que contiene `public_html`.

| Contenido del ZIP | Destino |
|---|---|
| Contenido de `SENUBIA/public/` | Dentro de `public_html/` |
| `SENUBIA/app/` | `app/`, al lado de `public_html/` |
| `SENUBIA/database/` | `database/`, al lado de `public_html/` |
| `SENUBIA/storage/` | `storage/`, al lado de `public_html/` |
| `SENUBIA/docs/` y `tests/` | Conservar en tu PC; no son necesarios en el sitio público |

El backend busca `../app/` y `../storage/` desde la carpeta pública. Si el directorio público de tu subdominio tiene otro nombre, el criterio es el mismo: `app`, `database` y `storage` deben ser sus carpetas hermanas.

**No copies estas tres carpetas dentro del directorio público. No dejes el ZIP en una URL pública.** Se incluyen reglas `.htaccess` de defensa adicional, pero el diseño correcto mantiene los secretos fuera de la raíz web.

Si el plan permite cambiar el document root, otra opción es subir la carpeta SENUBIA completa fuera de la raíz pública y apuntar el sitio a `SENUBIA/public/`. No ejecutes ambos métodos a la vez.

## 4. Permisos

PHP necesita escribir en `storage/` y `storage/private/`. Usá los permisos y propiedad adecuados para tu cuenta de hosting. No habilites 777 como solución general. El instalador comprobará escritura.

## 5. Abrir el asistente

Ingresá a `https://tu-dominio/install/`.

1. Revisá que todos los requisitos estén aprobados.
2. Abrí el archivo privado `storage/setup.key` desde tu PC o el Administrador de archivos y pegá su contenido en “Clave de instalación”. No lo compartas.
3. Completá servidor, puerto, base, usuario y contraseña de MySQL.
4. Ingresá la URL HTTPS definitiva, sin barra al final. Si instalaste en una subcarpeta, incluí esa subcarpeta en la URL.
5. Completá nombre, correo y una contraseña del SuperAdmin de al menos 12 caracteres.
6. Pulsá “Instalar SENUBIA”. Se crearán las tablas y los cinco planes sin publicar. No se cargan datos de alumnos ni precios ficticios.

Si necesitás corregir datos antes de finalizar, el formulario nunca vuelve a mostrar tus contraseñas.

## 6. Finalizar

El asistente crea `storage/config.php`, crea `storage/installed.lock` y elimina `storage/setup.key`. Conservá una copia privada de la configuración: contiene la clave necesaria para descifrar las credenciales de cobro. No la envíes por chat ni la subas a GitHub.

Borrá la carpeta pública `install/` después de completar la instalación. El bloqueo también impide reutilizarla si se conserva accidentalmente.

## 7. Configurar como SuperAdmin

1. Iniciá sesión.
2. En “Planes y suscripciones” fijá precios en ARS, duración y cupo. Activá “Publicar” cuando estén definidos.
3. En “Instituciones” creá la primera institución.
4. Asignale una suscripción inicial desde “Suscripción”. Podés usar un período piloto acordado.
5. Pulsá “Administrar” y creá al administrador institucional en “Usuarios y roles”.
6. En “Cobros de SENUBIA” configurá tus cuentas bancarias con logos y tus credenciales de Mercado Pago para las suscripciones.
7. Seleccioná la institución y configurá “Medios de cobro institucionales” con las cuentas **de esa institución** para sus alumnos. No utilices tus credenciales de plataforma si el destinatario debe ser el colegio.
8. Creá docentes, personal, alumnos y responsables; luego vinculá los legajos con sus usuarios.

## 8. Instalar la PWA

Abrí el sitio HTTPS en Chrome/Edge o Safari según el dispositivo. Usá “Instalar aplicación” desde SENUBIA o la opción del navegador. En iPhone/iPad: Compartir → Agregar a pantalla de inicio. La disponibilidad del diálogo depende del navegador.

La aplicación instalada usa la misma URL y base central. **Los datos requieren conexión en esta versión**; sin Internet se muestra una pantalla informativa.

## 9. Probar antes de usar datos reales

- Crear dos instituciones de prueba y comprobar que no pueden consultar datos de la otra.
- Crear un docente, asignar su materia y comprobar que no ve materias ajenas.
- Publicar un recibo PDF y probar aceptación, revisión y nueva versión.
- Configurar una plantilla del reloj e importar dos veces el mismo archivo: la segunda carga debe omitir duplicados.
- Crear una cuota y probar transferencia con aprobación por la institución.
- Probar una suscripción por transferencia y por Mercado Pago usando credenciales de prueba.
- Confirmar que ningún archivo de `storage/` sea accesible por URL pública.
- Generar y restaurar un respaldo en un entorno separado.

## 10. Respaldos y recuperación

Respaldá juntos: base MySQL mediante hPanel/phpMyAdmin, `storage/config.php` y `storage/private/`. Conservá varias versiones fuera del servidor y verificá una restauración. Respaldar solo el ZIP no conserva tus datos.

Si la instalación falla **antes de guardar config.php**, puede haber tablas parcialmente creadas: borrá solamente la base vacía exclusiva que acababas de preparar y recreala; volvé a ejecutar el asistente. No ejecutes esta recuperación en una instalación que ya tenga datos.

Si existe `config.php` pero falta `installed.lock`, el asistente se bloquea de forma preventiva. Revisá primero el error con un técnico. No borres la configuración ni regeneres su clave sobre una base con datos. En una instalación nueva sin datos de producción, podés restaurar las carpetas desde el ZIP y usar otra base vacía.

Errores 500/503: comprobá ubicación de carpetas, extensiones, versión PHP y logs del hosting. No publiques los mensajes detallados ni contraseñas.

## Acceso por institución: subdominios

El formato principal es **`https://sanmiguel.senubia.com.ar`**. El código de institución (`sanmiguel`) determina el subdominio y debe ser único. No se permiten espacios, mayúsculas ni puntos dentro del código.

El mismo dominio central y los subdominios deben servir **la misma carpeta pública y la misma configuración privada**, no copias separadas del sistema.

1. Apuntar el dominio `senubia.com.ar` al alojamiento y completar la instalación central con esa URL HTTPS.
2. En DNS crear el registro del subdominio, por ejemplo `sanmiguel`, apuntando al mismo servidor. Si tu plan y configuración lo permiten, podés usar un registro comodín `*` para dirigir todos los subdominios al mismo destino.
3. En el alojamiento, configurar el subdominio o virtual host para que utilice **el mismo document root** de SENUBIA. Un registro DNS por sí solo no configura el sitio web.
4. Activar un certificado HTTPS válido para cada subdominio. Un certificado del dominio raíz no cubre automáticamente sus subdominios. Un comodín puede servir si tu proveedor y plan lo admiten; en caso contrario configurar cada subdominio y su certificado.
5. Crear la institución con código `sanmiguel` desde el SuperAdmin.
6. Abrir `https://sanmiguel.senubia.com.ar`: debe mostrar el nombre institucional en el ingreso y cargar sus datos después de autenticarse.
7. Probar con una cuenta de otra institución: el acceso debe rechazarse.

**Alternativa:** `https://senubia.com.ar/sanmiguel`, mediante la regla `.htaccess` incluida. Esta URL también identifica la institución; no requiere DNS adicional. Usar el subdominio como enlace que se comparte con la comunidad educativa.

El paquete no registra el dominio, no crea registros DNS ni emite certificados por sí solo. Según la documentación de Hostinger, el certificado SSL wildcard se admite en VPS; en Web/Cloud se deben configurar certificados para los subdominios individuales. Un registro DNS wildcard no elimina la necesidad de crear los subdominios en el alojamiento. La posibilidad de compartir document root debe verificarse en el plan. No se garantiza que baste con crear un subdominio en hPanel: verificar su carpeta de destino.

Cada subdominio mantiene su propia sesión mediante cookie de host. No hay inicio de sesión único automático entre subdominios. El SuperAdmin puede ingresar con la misma cuenta, pero debe autenticarse en el subdominio si todavía no tiene sesión allí.

La manifestación PWA se resuelve dentro del dominio desde el que se instala. Para un acceso institucional directo, instalarla desde el subdominio de la institución.

Referencias oficiales de alojamiento:

- https://www.hostinger.com/support/1583405-how-to-create-and-delete-subdomains-in-hostinger/
- https://www.hostinger.com/support/4468886-how-to-manage-a-records-at-hostinger/
- https://www.hostinger.com/support/1583278-introduction-to-ssl-at-hostinger/
