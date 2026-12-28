# Arquitectura

## Capas

- `public/`: única raíz web. Contiene interfaz PWA, instalador y puntos de entrada API/archivos.
- `app/bootstrap.php`: conexión PDO, sesión, CSRF, roles, autorización por institución y helpers.
- `app/modules.php`: definición central de módulos, campos y roles de escritura.
- `app/payments.php`: confirmación de cobros y activación transaccional de suscripciones.
- `app/routes/`: controladores PHP organizados por dominio.
- `database/schema.sql`: esquema inicial MySQL/MariaDB.
- `storage/config.php`: generado por el instalador, fuera de la web.
- `storage/private/`: documentos y logos con nombres aleatorios, acceso autenticado mediante file.php.
- `storage/installed.lock`: bloqueo de instalación.

## Instituciones y permisos

Cada cuenta global pertenece a una o más instituciones mediante `memberships`. Los roles se asignan por institución. La sesión guarda la institución seleccionada, pero el servidor vuelve a comprobar la pertenencia y el estado activo. El SuperAdmin puede seleccionar cualquier institución.

Los recursos incorporan `tenant_id`. Las operaciones de lectura, modificación, eliminación, referencias y adjuntos verifican la institución en el servidor; los identificadores enviados por el navegador no bastan para autorizar acceso. Para docentes se comprueba además la asignación de curso y para familias/alumnos la relación con el legajo.

La separación es lógica dentro de una base compartida, no aislamiento por bases físicas. La primera versión utiliza recursos JSON validados por módulo. Las tablas de usuarios, instituciones, planes, suscripciones, pagos y archivos son relacionales. Una evolución debe normalizar las consultas académicas de alto volumen y añadir paginación SQL.

## Suscripciones

Cinco planes iniciales editables. Una suscripción pertenece a una institución y define vigencia y plan. Los alumnos activos cuentan por legajo único. La escritura de altas/reactivaciones toma un bloqueo sobre la institución antes de comprobar el cupo.

Un vencimiento impide la escritura académica y administrativa ordinaria. Se conservan lectura, acceso a recibos y respuestas del empleado, y funciones necesarias para renovar la suscripción. La desactivación de una institución por SuperAdmin impide su acceso operativo.

## Cobros

`owner_id=0` identifica al proveedor SENUBIA. Un `owner_id` de institución identifica al colegio receptor de cuotas. La operación de pago fija receptor, importe, moneda, referencia y concepto en el servidor. Las credenciales no se devuelven al frontend.

Las transferencias requieren comprobante privado y revisión autorizada. Mercado Pago se confirma mediante consulta autenticada a su API. Las notificaciones firmadas no sustituyen la consulta del estado real. La confirmación usa transacción y bloqueos para evitar duplicar renovaciones o cancelar dos veces una cuota.

## PWA

El Service Worker almacena solo una lista explícita de recursos estáticos. No almacena respuestas de API, PDFs, recibos ni páginas autenticadas. El modo offline muestra una pantalla informativa; no admite editar ni consultar datos personales.

## UI/UX heredada

`public/assets/sitra.css` es una copia íntegra del CSS del commit de SITRA indicado en README. `senubia.css` añade adaptaciones sin alterar ese archivo. La aplicación mantiene la familia visual y de navegación, con pantallas nuevas para el dominio educativo.

## Identificación por URL

Se admiten el dominio central configurado y un subdominio directo correspondiente al código de una institución activa. Se rechazan dominios inesperados y subdominios sin institución. Cada host utiliza cookies de sesión sin atributo Domain compartido. Como alternativa, Apache/LiteSpeed puede resolver `/codigo` con la regla incluida. La etiqueta base conserva los recursos y API en su carpeta pública correcta.

## Migración

`migration_runs` registra los lotes confirmados y `migration_links` vincula identificadores de origen con registros locales. Cada vínculo conserva la fila original y su huella para reconocer repeticiones o cambios. La importación usa una transacción de lote; la previsualización revierte todas sus operaciones y cualquier error impide confirmar el lote. Los conjuntos no convertidos se marcan como archivados, sin alterar saldos ni estados de pago.
