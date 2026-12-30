# SENUBIA 0.2.1 — Interfaz y flujos SITRA

SENUBIA Una innovación de [Electrónica Gambino](https://electronicagambino.com/). PHP 8.2+ y MySQL/MariaDB.

Para actualizar la instalación existente o instalar en XAMPP/Hostinger, leer **LEEME_PRIMERO.txt** y **docs/ACTUALIZAR_021.md**. Conservar configuración, documentos y base de datos. No reinstalar una instalación existente.

Se recuperan la pantalla y métodos de acceso de SITRA, perfil, roles, notificaciones, chat, Calculín, calculadora, guía, configuración e integraciones. Registros se elimina de la navegación y API. Configuraciones → Actualizaciones permite validar, aplicar y revertir patches con respaldo de archivos e historial. Se conservan los módulos educativos y SaaS. Google, SMTP e IA requieren configuración y validación con cuentas reales.

## Novedades 0.2.1

Dashboards por perfil, Roles y Perfiles, bandeja de Notificaciones, Auditoría filtrada, lateral contraído solo con iconos y Estadísticas PWA de SuperAdmin con actualización cada 10 segundos. El ZIP de distribución contiene el patch compatible con 0.2.0 dentro de `actualizaciones/`.

## Planes incluidos

| Plan inicial | Alumnos activos máximos | Precio inicial | Publicación inicial |
|---|---:|---:|---|
| Standar | 150 | A configurar | No publicado |
| Plan 300 | 300 | A configurar | No publicado |
| Plan 500 | 500 | A configurar | No publicado |
| Plan 750 | 750 | A configurar | No publicado |
| Plan +1000 | Sin límite inicial; editable | A configurar | No publicado |

Los nombres, cupos, importes en ARS y duración de cada período son editables por el SuperAdmin. El cupo cuenta alumnos activos únicos, no inscripciones. Un alumno retirado debe marcarse inactivo para liberar su cupo. El último plan queda sin límite hasta que lo ajustes; también puede contratarse al superar 750. No se inventó un sexto plan para cubrir 751–1000.

Las renovaciones son **pagos por período**, no débitos automáticos de Mercado Pago. Una transferencia exige revisión y aprobación; un pago de Mercado Pago se confirma consultando su API. El vencimiento se controla en cada operación, sin depender de un cron.

## Documentación

- `docs/INSTALAR_HOSTINGER.html`: guía visual que podés abrir desde el celular o PC.
- `docs/INSTALAR_HOSTINGER.md`: pasos y recuperación de instalación.
- `docs/ALCANCE_Y_LIMITACIONES.md`: funciones entregadas y pendientes.
- `docs/ARQUITECTURA.md`: estructura y aislamiento entre instituciones.
- `docs/MERCADOPAGO.md`: credenciales, notificaciones y pruebas.
- `docs/MIGRACION_GENUBE.md`: asistente de importación y límites de la migración desde GENUBE.
- `docs/OPERACION.md`: alta de institución, Aula Virtual, recibos y asistencia.
- `docs/VERIFICACION.md`: pruebas realizadas y límites de la validación.

## Procedencia

Base visual: repositorio del usuario `fmgambino/pwaSITRA`, rama `dev`, commit `2010a6261789cca63d556f1d3e90b8818ff4b29a`. La versión de SITRA se conserva fuera de este paquete y no se modificó ni publicó el repositorio original.

## Acceso por institución

Formato principal: **`https://sanmiguel.senubia.com.ar`**. La aplicación identifica a la institución mediante su código. Se conserva la alternativa `https://senubia.com.ar/sanmiguel`. Los subdominios requieren configuración DNS, carpeta compartida y HTTPS en Hostinger; el paquete no registra dominios ni modifica DNS. Consultar la guía antes de habilitarlos.

## Migración desde GENUBE

Se incluye un importador genérico CSV/TXT por etapas con mapeo de columnas, previsualización, validación de referencias, control de cupo, conservación de filas originales e identificación de duplicados. Si un lote tiene errores no se confirma ningún cambio. Los datos sin conversión pueden archivarse con identificación expresa.

**No se garantiza migrar todo GENUBE sin revisar exportaciones reales.** No hay acceso directo a su base ni conector oficial. Documentos masivos, pagos históricos, reglas salariales y estructuras no representadas necesitan conversores y validación específicos.
