# Verificación de SENUBIA 0.2.0

Fecha: 28/12/2026. Entorno local aislado: PHP 8.2.32, MariaDB 11.8.9 y Chromium Headless 156 con Playwright. No se utilizaron datos personales reales, cuentas de cobro reales ni credenciales del usuario.

## Comprobaciones ejecutadas

- Sintaxis PHP de todos los archivos y sintaxis JavaScript del frontend y Service Worker.
- La hoja `sitra.css` coincide byte por byte con la versión del repositorio de origen.
- Instalador sobre base vacía: crea esquema, SuperAdmin y los cinco planes esperados; queda bloqueado al terminar.
- Autenticación y protección CSRF.
- Un administrador institucional no puede administrar los planes globales ni seleccionar otra institución ajena.
- Datos de dos instituciones aislados; revisión de cobros ajenos rechazada.
- Docente limitado a sus cursos/alumnos, carga de contenidos y tareas.
- Entrega de alumno y calificación docente; intento de autocalificación rechazado.
- Recibos visibles únicamente para el empleado y roles autorizados.
- Aceptación, solicitud de revisión, respuesta administrativa y conservación de historial.
- Aviso interno de recibo y rechazo de descarga de PDF por un docente ajeno.
- Importación de reloj con mapeo de encabezados, previsualización, fila inválida y duplicados omitidos al repetir.
- Cuentas de plataforma e institución separadas.
- Transferencia de una familia, comprobante privado, revisión por su institución y prevención de aprobación repetida.
- Suscripción pagada por transferencia: activación/renovación del período.
- Cupo de alumnos comprobado en servidor y rechazo de edición con revisión desactualizada.
- Suscripción vencida: bloquea escritura ordinaria y conserva consulta/renovación.
- Webhook sin configuración rechazado; no se simuló una respuesta aprobada de Mercado Pago como si fuese un cobro real.
- Resolución de institución por subdominio, rechazo de institución inexistente y de acceso con cuenta ajena.
- Importador: previsualización sin cambios persistidos, confirmación, repetición sin duplicados, reversión completa ante un error y archivo de originales.
- Inicio de sesión real en subdominio institucional local y previsualización desde el asistente de migración.
- Navegación de interfaz en escritorio y viewport móvil 390 × 844; apertura de formularios y vistas de recibos/cuotas.
- Footer exacto y enlace a `https://electronicagambino.com/`.
- Registro del Service Worker, recursos estáticos disponibles y pantalla offline.
- Verificación de que API y archivos privados no aparecen en la caché PWA.

## Límites de esta validación

No se desplegó en una cuenta real de Hostinger. No se configuraron DNS ni certificados reales. Las reglas Apache/LiteSpeed de `.htaccess` requieren la comprobación final en el alojamiento; el servidor de pruebas PHP no interpreta esas reglas.

No se ejecutaron pruebas de carga ni se certifica escalabilidad para miles de alumnos. La prueba de cupo usa una frontera reducida configurada temporalmente en un entorno de prueba.

No se probó Mercado Pago con cuentas ni credenciales del titular, no se ejecutaron cobros reales, y el Webhook firmado debe validarse con notificaciones del proveedor en HTTPS.

La migración se probó con CSV de prueba, no con una exportación real de GENUBE. La capacidad de convertir todos sus conjuntos de datos sigue pendiente de analizar archivos reales y de implementar los conversores específicos que hagan falta.

Las pruebas no certifican cálculos salariales, contabilidad formal, firma digital, tratamiento legal o conformidad de protección de datos. Esas funciones avanzadas no forman parte de esta entrega operativa.

## Ampliación 0.2.0

Todas las comprobaciones pasaron en la ejecución final con los cambios de esta entrega:

- Perfil, permisos limitados por rol, registro pendiente y aprobación institucional.
- Chat privado/grupal, lectura, archivos autorizados y avisos con destinatarios.
- Credenciales de integraciones ocultas en respuestas, estado OAuth inválido rechazado y desactivación de IA respetada.
- Actualizador: rechazo de usuario sin privilegios, hashes alterados, traversal, contraseña incorrecta y reaplicación; aplicación y reversión conservando config.php.
- Navegador: calculadora con teclado y porcentajes, apodo de Calculín, recorrido guiado y ausencia del módulo Registros.
- Navegador: carga del ZIP, validación, contraseña, aplicación 0.2.0 → 0.2.1 y reversión 0.2.1 → 0.2.0 desde Configuraciones → Actualizaciones.

Se usan cuentas sintéticas. No se ha publicado en la cuenta real de Hostinger ni probado Google, SMTP, IA o cobros con credenciales reales. El entorno HTTP integrado valida la aplicación; los bloqueos de .htaccess requieren Apache/LiteSpeed. Las pruebas de Apache de 0.1.2 quedan identificadas por separado y no se presentan como una ejecución de esta entrega completa bajo Windows.
