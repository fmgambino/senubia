# Alcance real de la versión 0.2.1

La entrega es un piloto instalable de SENUBIA. No se deben confundir las funciones implementadas con el alcance futuro de la plataforma.

| Área | Implementado | Pendiente / límite |
|---|---|---|
| Instalación | Asistente web con requisitos, MySQL, creación de SuperAdmin y bloqueo posterior | Despliegue y validación en la cuenta real de Hostinger |
| UI/UX | CSS original de SITRA, acceso, cabecera, lateral, tarjetas, tablas, diálogos, tema y navegación móvil | Registros retirado; módulos nuevos adaptados al mismo patrón visual; backend PHP en lugar de Supabase |
| Migración GENUBE | Asistente genérico CSV/TXT, mapeo, previsualización, validación, originales, duplicados y lotes atómicos | Adaptador confirmado contra exportaciones reales, documentos masivos, pagos históricos operativos y migración integral |
| SaaS | Instituciones aisladas por tenant, roles múltiples, planes editables, cupos, vigencia y suspensión | Alta pública autogestionada, pruebas gratuitas automatizadas y métricas comerciales avanzadas |
| Suscripciones | Pagos por período, aprobación de transferencias y asignación manual auditada | Débito recurrente automático, facturas fiscales, prorrateos y cupones |
| Transferencias | Cuentas y logos por receptor, comprobantes privados, revisión/aprobación/rechazo | Conciliación automática con bancos y validación del dígito verificador del CBU |
| Mercado Pago | Configuración cifrada independiente por receptor, Checkout Pro vía Preferences, firma Webhook y consulta del pago, validación de referencia/importe/moneda | Pruebas con credenciales reales/test del titular; reembolsos y contracargos automáticos, OAuth de vinculación y migración a Orders |
| Personas | Legajos, responsables, vínculos de usuario y estado activo | Importación masiva de alumnos y formularios públicos de inscripción |
| Académica | Cursos/materias, docentes asignados, matrículas, notas publicadas o privadas, asistencia y convivencia | Generación oficial de boletines PDF, cálculo de promoción y horarios con detección de conflictos |
| Aula | Contenidos, enlaces/adjuntos, clases externas, tareas/evaluaciones de entrega, devoluciones, notas, foro y registro de progreso | Cuestionarios autocorregidos, certificados QR, rúbricas, calificación automática a boletín y alojamiento/transcodificación de videos |
| Contabilidad | Cuotas individuales, cuentas a cobrar según alumno, pagos confirmados, gastos/proveedores y registros | Libro diario, mayor, balance, conciliación bancaria, cálculo de intereses/bonificaciones, cuotas masivas y facturación electrónica |
| Personal | Legajos docente/no docente, cargos/horas en legajo, novedades y licencias | Motor de convenios, nomencladores y reglas automáticas de presentismo |
| Haberes | Importes cargados manualmente, neto informativo, publicación de PDF, acceso personal, aceptación/revisión con adjuntos, respuesta, versiones e historial | Cálculo legal del sueldo, SAC o deducciones; firma digital y generación del recibo desde conceptos |
| Asistencia personal | Plantillas CSV/TXT, encabezados, formatos de fecha, zona horaria, vinculación de legajos, previsualización, errores y duplicados | XLSX, conexión al reloj por API/conector local, reglas de tardanza/nocturnidad y pase automático a haberes |
| Comunicación | Comunicados, lectura, calendario, avisos internos de recibos y revisiones | Chat privado/grupal por sondeo cada 5 segundos y SMTP configurables incluidos; push nativo pendiente |
| Tablero | Dashboard específico por perfil, métricas visibles, accesos, actividad propia y datos recientes | Estadísticas predictivas |
| Estadísticas PWA | SuperAdmin: estado, almacenamiento, visitas, procedencia referente, dispositivos, actividad reciente y gráficos; refresco cada 10 segundos | GeoIP, cupo contratado de Hostinger y monitor externo de disponibilidad |
| IA | Calculín local, guía, voz del navegador, apodo por dispositivo y conexión opcional Gemini/Groq/OpenRouter con límites propios | Requiere claves/modelos reales; sin envío automático de datos institucionales; sin saldo real del proveedor |
| PWA | Manifest, instalación compatible, iconos, recursos estáticos y pantalla sin conexión | Los datos y las operaciones requieren Internet. No hay IndexedDB ni cola de cambios offline |
| Auditoría | Eventos de acceso, modificaciones, cobros y revisiones | Auditoría inmutable externa y restauración de versiones generales |
| Respaldos | Exportación JSON de datos autorizados y respaldos privados de archivos al aplicar patches | Patches desde Configuraciones → Actualizaciones, historial y reversión de última versión incluidos; restauración completa MySQL/documentos externa |

## Límites operativos

- Una base compartida con separación lógica por institución. No se entrega una base física por institución.
- Solo ARS para pagos en esta versión.
- Un alumno admite un usuario de alumno y un responsable familiar principal. Otros responsables por alumno quedan pendientes.
- Para vincular al mismo usuario con otra institución, el SuperAdmin utiliza “Vincular cuenta existente”. El administrador institucional no puede apropiarse de una cuenta por conocer su correo.
- Las materias se representan como registros de curso/materia; no se genera automáticamente una estructura curricular ni la promoción de ciclo.
- Las calificaciones de tareas son independientes de las calificaciones académicas. El docente debe publicarlas en el módulo académico.
- Los docentes solo gestionan sus materias asignadas. Los roles institucionales de dirección/secretaría/preceptor tienen alcance según su función.
- Los archivos se limitan a 10 MB: PDF, PNG, JPEG, WEBP, TXT, ZIP, DOCX o XLSX según propósito; logos únicamente en formato imagen. No se admiten ejecutables, HTML ni SVG aportados por usuarios.
- Los documentos privados se sirven mediante PHP con verificación de acceso. Nunca se incluyen en el caché PWA.
- No hay contraseña por defecto. El instalador solicita la contraseña del SuperAdmin; las cuentas institucionales reciben contraseñas definidas por administración.
- Recuperación por correo requiere SMTP. Registro y Google dejan nuevas cuentas institucionales pendientes de aprobación. Google necesita OAuth configurado por dominio.
- El listado se filtra y pagina en el cliente tras recibir los datos autorizados. Para instituciones grandes se debe añadir paginación de consultas y medir carga antes de vender el servicio a escala.
- El servicio requiere validar las políticas de privacidad, retención y gestión de datos de cada institución. No se incluyen documentos legales contractuales definitivos.

## Salida a producción

Realizar primero un piloto con datos de prueba. Validar flujos reales, respaldos/restauración, archivos privados bajo Apache/LiteSpeed, HTTPS, cuentas de cobro y capacidad de alojamiento. La configuración de credenciales no equivale a una integración homologada. La prueba automatizada local no reemplaza esas comprobaciones.
