# Migración de GENUBE a SENUBIA

## Qué permite esta entrega

SENUBIA incluye un **asistente genérico de importación de exportaciones autorizadas**. No es un conector oficial de GENUBE, no solicita sus contraseñas y no se conecta a su base privada. La migración completa de una institución exige analizar archivos reales y verificar que el sistema de origen permita exportar toda la información.

La documentación pública consultada de GENUBE no permitió confirmar un formato de exportación integral ni una API pública de migración. Por eso no se garantiza compatibilidad total sin una muestra y un inventario de datos.

## Solicitar las exportaciones

La institución debe pedir a su proveedor los datos que le correspondan, con identificadores y relaciones conservados:

| Conjunto | Incluir |
|---|---|
| Personas | Alumnos, responsables y sus vínculos; personal docente/no docente; identificadores únicos |
| Organización | Sedes, niveles, años lectivos, cursos, divisiones, materias y asignaciones |
| Académica | Matrículas históricas, calificaciones, asistencias, justificaciones y convivencia |
| Administración | Conceptos, cuotas, vencimientos, becas, bonificaciones, saldos y movimientos |
| Cobros | Recibos, pagos, anulaciones y referencias de conciliación |
| Personal | Cargos, horas, antigüedad, novedades, licencias y marcaciones |
| Haberes | Conceptos y liquidaciones, recibos PDF e historial disponible |
| Comunicación | Comunicados, destinatarios y constancias de lectura |
| Aula | Contenidos, tareas, entregas, archivos y evaluaciones, si existen y son exportables |
| Documentos | Archivos originales con una tabla que identifique a qué alumno/empleado/registro pertenecen |

CSV UTF-8 o JSON estructurado son preferibles a PDF como fuente de datos. El asistente inicial admite CSV/TXT delimitado; convertir Excel a CSV antes de cargarlo. Los PDFs se conservan como documentos, no se convierten automáticamente en datos contables o académicos.

## Procedimiento del asistente

1. Crear la institución en SENUBIA, asignar un plan que cubra sus alumnos activos y preparar un entorno piloto.
2. Respaldar la exportación original fuera del servidor. No modificarla como única copia.
3. Entrar como Administrador institucional o SuperAdmin y abrir **Migración desde GENUBE**.
4. Elegir el tipo de datos y un archivo de hasta 500 filas por lote, con encabezados y máximo 2 MB.
5. Elegir separador y mapear columnas. El campo `external_id` debe identificar de forma única cada registro en el origen.
6. Para campos ausentes puede indicarse un valor fijo. Los importes deben usar punto decimal sin separadores de miles y las fechas `YYYY-MM-DD`.
7. Validar y revisar la previsualización. Las referencias deben existir en SENUBIA o haberse migrado antes.
8. Corregir errores antes de aplicar. **Si hay cualquier error, no se confirma ningún cambio del lote.**
9. Aplicar el lote validado. Guardar el informe descargado. Para nuevos usuarios puede contener contraseñas iniciales que no vuelven a mostrarse y deben entregarse por un canal privado.
10. Revisar conteos, vínculos, saldos, documentos y permisos con los responsables de la institución antes de autorizar el cambio definitivo.

## Orden de importación

Usuarios → Alumnos y Personal → Cursos → Matrículas → Calificaciones/Asistencias/Cuotas → Contenidos/Tareas → Entregas/Progreso → Documentación y datos sin conversión.

- En la columna de roles utilizar códigos SENUBIA: `admin,director,secretary,accountant,hr,teacher,preceptor,student,guardian,staff`.
- Una referencia `guardian_id`, `user_id` o `teacher_id` debe contener el `external_id` del usuario importado desde el mismo origen.
- `student_id` y `course_id` deben referirse a identificadores originales importados en las etapas correspondientes.
- Para vincular explícitamente un ID que ya existe en SENUBIA se admite `@123`. El servidor verifica que pertenezca a la institución y al tipo correcto.
- `file_id` es un ID de archivo ya cargado en SENUBIA. No se aceptan rutas externas como documentos válidos. La vinculación masiva de PDFs desde un paquete GENUBE requiere un adaptador específico, todavía pendiente.
- El nombre de origen debe permanecer igual entre lotes, por ejemplo `GENUBE-ISM-2026`. Cambiarlo crea un espacio diferente de referencias y podría intentar duplicar datos.

## Duplicados y diferencias

Se conserva una tabla por institución, origen, tipo e identificador original. Repetir un lote idéntico omite lo ya migrado. Si cambia el contenido de una referencia importada, el asistente lo reporta para conciliación y no sobrescribe silenciosamente.

Se conserva la fila original junto con el vínculo al registro SENUBIA. El módulo ofrece descargar los originales de un lote como JSON. El original exportado completo debe seguir respaldado por la institución.

## Archivo de conservación

La opción “Archivo de conservación sin conversión” preserva filas exportadas, incluidas columnas para las que todavía no existe un destino operativo. Se identifica como **archivado**, no como convertido. Un historial de pagos archivado no cancela cuotas, no activa suscripciones y no genera asientos contables.

Puede conservarse así información estructurada no soportada, mientras se desarrolla y valida su conversor. No reemplaza la migración funcional ni conserva por sí mismo los documentos binarios referenciados.

## Lo que no puede prometerse todavía

- Migración “de todo” sin exportaciones completas y revisión de los formatos reales.
- Transferir contraseñas de GENUBE. En SENUBIA se crean credenciales nuevas; no se importa un hash ajeno.
- Transferir automáticamente tokens, autorizaciones de Mercado Pago, firmas digitales o configuraciones privadas del proveedor.
- Convertir fórmulas salariales, firmas, trazas probatorias o reglas contables sin validación profesional.
- Migrar pagos históricos como pagos operativos mediante el importador de recursos: requieren un conversor y conciliación específicos.
- Migrar archivos masivos, varios responsables por alumno o estructuras que SENUBIA aún no representa sin adaptar el modelo.

**Criterio de cierre:** acordar por conjunto los totales de origen y destino, saldos, relaciones y documentos; probar accesos con cada perfil y obtener la conformidad institucional. Mantener el sistema de origen disponible para consulta durante la transición según lo que se acuerde con el proveedor.

Se incluyen plantillas didácticas en `templates/migracion/`. Son formatos SENUBIA, no formatos confirmados de exportación de GENUBE.
