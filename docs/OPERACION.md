# Operación inicial

## Alta de una institución

SuperAdmin → Instituciones → Agregar. Indicar nombre y código único. Asignar plan y vigencia. Seleccionar la institución desde el encabezado o “Administrar”. Crear al administrador institucional en Usuarios y roles. Para trabajar en otra institución cambiar la selección; las consultas verifican en el servidor que el usuario tenga pertenencia a ella.

## Roles

SuperAdmin tiene acceso global. Cada institución puede asignar uno o varios roles: Administrador, Directivo, Secretaría, Contable, Personal y Haberes, Docente, Preceptor, Alumno, Responsable familiar o Personal no docente. Los permisos son predefinidos en esta versión; no hay editor de permisos individuales.

Para un secretario o preceptor que también sea empleado, asignar su rol operativo y, si corresponde, “Personal no docente”. Los docentes y el personal no docente acceden a sus recibos publicados, legajo y marcaciones propios. Un administrador o responsable de haberes puede consultar los recibos para su gestión.

## Alumnos y matrículas

1. Crear las cuentas de los responsables familiares y de alumnos si tendrán acceso.
2. Crear el legajo de alumno y vincular sus cuentas. Marcarlo activo para contabilizarlo dentro del plan.
3. Crear el curso/materia indicando docente y ciclo lectivo.
4. Crear la inscripción del alumno en ese curso/materia.
5. El docente verá sus materias y alumnos inscriptos. El responsable verá solamente a su alumno vinculado.
6. Un alumno único puede tener varias matrículas; solo cuenta una vez para el plan.

Al alcanzar el cupo se bloquea el alta/reactivación de alumnos activos, pero se conservan los existentes. Para liberar un cupo editar al alumno y desmarcar “Alumno activo”. No se borran legajos con relaciones.

## Aula Virtual

El docente publica contenidos y tareas dentro de su curso asignado. Los enlaces externos deben usar HTTPS. La clase en vivo se realiza en el proveedor externo configurado mediante enlace; SENUBIA no hospeda videollamadas.

Para una entrega, el alumno abre Aula → Entregas → Agregar y selecciona la tarea; puede escribir una respuesta y adjuntar PDF, texto o imagen. El vencimiento se comprueba en el servidor. El docente revisa la entrega, ingresa la calificación y devolución. Un alumno no puede asignarse su nota.

“Mi progreso” permite que el alumno marque una lección como completada; es un registro manual, no prueba automática de que vio un video. El foro consiste en mensajes asociados al curso, sin chat en tiempo real. El banco de preguntas guarda preguntas y respuestas de referencia visibles para docentes; no genera cuestionarios autocorregidos.

## Cuotas y pagos

Contabilidad crea una cuota vinculada con el alumno. La familia puede verla y crear su operación de pago. La opción “Pagar” utiliza las cuentas de la institución propietaria de la cuota. Los registros de pago y las cuotas con operaciones no se modifican libremente para conservar trazabilidad. En esta versión no hay notas de crédito ni conciliación automática.

## Personal y recibos

1. Crear la cuenta del empleado y sus roles.
2. Crear su legajo con cargo, tipo docente/no docente y código del reloj.
3. En Recibos de haberes → Agregar: elegir empleado y período, cargar haberes y deducciones informativos y adjuntar el PDF ya calculado por el responsable contable.
4. Publicar. El empleado recibe un comunicado interno y lo encuentra en Mis recibos.
5. Puede descargar, aceptar o solicitar revisión con motivo y adjunto.
6. Administración recibe un aviso y puede responder En revisión o Resuelto.
7. Un PDF publicado no se sobrescribe. “Reemplazar recibo” crea una versión nueva y conserva la anterior y sus respuestas.

Las respuestas registran usuario, fecha y hora del servidor. La aceptación es una constancia interna, no firma digital ni renuncia a reclamar. No reemplaza la validación laboral/contable del recibo.

## Reloj genérico

1. Exportar desde el software del reloj un CSV o TXT delimitado con encabezados, en UTF-8.
2. Crear una plantilla en Relojes y plantillas: separador, nombres exactos de las columnas, formato de fecha y zona horaria. No se importan huellas ni plantillas biométricas.
3. Cargar en los legajos de personal el mismo código que usa el reloj.
4. Abrir Asistencia del personal → Importar marcaciones.
5. Elegir plantilla y archivo. Pulsar Validar y previsualizar.
6. Revisar filas válidas, duplicadas y errores. Confirmar Importar filas válidas.
7. Los códigos no vinculados y fechas inválidas quedan informados con número de fila. Corregir el archivo o legajo y repetir; las marcaciones ya cargadas se omiten.

La fila original no se cambia: una aclaración o corrección se registra en observaciones. El identificador de duplicado combina institución, reloj, empleado, fecha/hora y evento.

## Exportación y auditoría

Los listados permiten búsqueda y paginación de 10 a 250 filas visibles. Exportar CSV incluye todos los registros que coinciden con la búsqueda, no solo la página actual. Los valores que podrían interpretarse como fórmulas se neutralizan en la exportación.

Auditoría muestra los últimos 100 eventos institucionales; la API admite páginas mediante limit/offset. No se registran contraseñas ni tokens de Mercado Pago.
