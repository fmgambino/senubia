# SENUBIA 0.2.1 — Actualización desde 0.2.0

La distribución completa incluye el código y un patch listo para instalar desde la PWA. No reinstalar ni importar nuevamente el esquema SQL.

## Instalar el patch

1. Respaldar la base MySQL y la carpeta completa de la instalación.
2. Extraer el ZIP de distribución en la PC. Buscar `actualizaciones/SENUBIA_Patch_0.2.0_a_0.2.1.zip`.
3. Ingresar como SuperAdmin a SENUBIA 0.2.0. Abrir **Configuraciones → Actualizaciones**.
4. Seleccionar ese ZIP interno, pulsar validar y comprobar versión destino 0.2.1. El ZIP de distribución completo no se carga en el actualizador.
5. Aplicar con la contraseña actual del SuperAdmin. Esperar la confirmación y recarga. Si el navegador conserva recursos antiguos, usar Ctrl+F5.
6. Comprobar Dashboard, Roles y Perfiles, Notificaciones, Auditoría y Estadísticas PWA. Contraer el lateral: solo deben verse sus iconos e indicador de conexión.

La extensión PHP ZIP y los permisos de escritura del código deben estar habilitados. Las tablas nuevas se crean automáticamente al iniciar la versión actualizada; son adicionales, no borran tablas existentes. Se conserva `storage/config.php`, el bloqueo del instalador, documentos privados y base de datos.

El actualizador permite revertir los archivos de la última actualización. Las tablas nuevas y los datos no se borran al revertir. El respaldo externo sigue siendo necesario para una recuperación completa.

## Alternativa manual y nueva instalación

Si la instalación todavía no es 0.2.0, usar el código completo y las instrucciones de `LEEME_PRIMERO.txt`. Para actualizar manualmente, copiar `app/`, `public/`, `database/`, `version.json`, `index.php` y `.htaccess` sobre las rutas existentes. Conservar storage completo y la base. No copiar el ZIP de patch a una ruta pública del servidor ni volver a ejecutar el instalador.

Una instalación nueva usa la distribución completa, una base vacía, PHP 8.2+, PDO MySQL, OpenSSL, cURL, Fileinfo y ZIP. Leer `docs/INSTALAR_HOSTINGER.md`.

## Qué cambia

| Área | Funcionalidad |
|---|---|
| Dashboard | Vista propia de SuperAdmin, administrador institucional, directivo, secretaría, docente, contable, RR.HH., preceptor, alumno, responsable y personal no docente. Métricas autorizadas, accesos, actividad propia y datos recientes. Si la cuenta tiene varios roles puede cambiar su vista sin adquirir permisos nuevos. |
| Roles y Perfiles | Catálogo de perfiles y cuentas asignadas, directorio global del SuperAdmin, asignación institucional desde Usuarios, permisos restrictivos y acceso al perfil profesional. |
| Notificaciones | Bandeja personal, todas/sin leer, lectura individual o masiva, avisos institucionales con destinatarios y avisos de plataforma para todas las instituciones o una concreta. Avisos automáticos al SuperAdmin sobre accesos, cambios de usuarios/datos y actualizaciones. |
| Menú | Modo contraído con iconos, títulos accesibles y ocultación de conexión textual, versión, instalar y contraer. Selector de ámbito global/institución para SuperAdmin. |
| Auditoría | Eventos de toda la plataforma para SuperAdmin; institución propia para administrador/directivo. Filtros de usuario/acción, fechas e institución, paginación real de 50 eventos y exportación CSV de la página filtrada. |
| Estadísticas PWA | Solo SuperAdmin. Estado de aplicación/MySQL, PHP y versión, medición de archivos, tamaño estimado de base, visitas, visitantes aproximados, activos, fuentes, dispositivos, módulos y gráfico diario. Exportación JSON. |

## Estadísticas: definición y límites

- Refresco cada 10 segundos con la pestaña visible. Los visitantes activos corresponden a los últimos 5 minutos; su presencia se actualiza cada 30 segundos con la sesión abierta.
- Se registra la entrada pública y la navegación autenticada. Se omiten bots reconocibles y cambios repetidos dentro de 3 segundos. Un visitante se aproxima por sesión; no equivale a una persona identificada.
- Procedencia significa dominio referente, cuando el navegador lo entrega. No se conservan las rutas ni consultas de ese referente. No hay geolocalización por ciudad/país sin una fuente GeoIP configurada: no se inventan ubicaciones.
- No se guardan IP, correo ni ubicación precisa en las visitas. La política de retención es 90 días; la limpieza se realiza por lotes durante nuevas visitas.
- Los archivos privados se miden como máximo una vez por minuto, con límite de 20.000 archivos por medición y aviso si es parcial. El tamaño de MySQL es una estimación del motor.
- El espacio libre del sistema de archivos **no es el cupo del plan de Hostinger**. La cuota contratada no está disponible mediante esta medición PHP y se informa como tal.
- No es un monitor externo de disponibilidad: si el servidor cae, la pantalla no puede recibir métricas nuevas y muestra el error de actualización.
- No se importan visitas históricas del ECOSISTEMA EG. Este contador comienza en la instalación actualizada. La referencia administrativa proporcionada no pudo consultarse mediante el acceso disponible; se implementaron los indicadores solicitados en el estilo de SENUBIA/SITRA.

## Verificación

Ver `VERIFICACION_021.md`. Se probaron la aplicación y el patch real de 0.2.0 a 0.2.1 sobre una copia aislada; no se desplegó automáticamente en Hostinger ni se modificó la PC del titular.
