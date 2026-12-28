# SENUBIA 0.1.2 — Corrección de acceso e inicio

Leé **LEEME_PRIMERO.txt** para actualizar o instalar. Esta distribución conserva el alcance piloto existente.

# SENUBIA 0.1.2 — Primera versión piloto instalable

**Sistema Educativo en la Nube con IA**  
SENUBIA Una innovación de [Electrónica Gambino](https://electronicagambino.com/)

Fecha: 28/12/2026. Backend PHP 8.2+, MySQL 8 o MariaDB 10.6+, frontend HTML/CSS/JavaScript. Sin Node.js, Python, Composer ni procesos permanentes para instalar o usar el producto en Hostinger.

## Leer primero

Esta es una **primera versión piloto funcional**, no una certificación de que todo el alcance conversado esté terminado ni una garantía de producción. Incluye aplicación, instalador web, base de datos, código fuente y documentación. No incluye datos reales de SITRA ni migra automáticamente los usuarios o registros de Supabase.

La interfaz reutiliza **sin modificaciones la hoja de estilos de SITRA**, junto con su patrón de cabecera, menú lateral, tablas, tarjetas, diálogos, modos claro/oscuro y barra móvil. Se reemplazó la lógica de Supabase por una API propia en PHP. No se copiaron las conexiones de SITRA, su información de demostración ni el archivo de trabajo Excel del repositorio.

**Los módulos avanzados pendientes se detallan en `docs/ALCANCE_Y_LIMITACIONES.md`.** En especial: IA externa, cálculo salarial automático, contabilidad de doble partida, facturación fiscal, certificados QR, boletines oficiales PDF, cuestionarios autocorregidos y sincronización de datos offline aún no están implementados. Los recibos sí se publican y gestionan a partir de PDF cargados por administración.

## Instalación rápida

1. Descomprimí el paquete en tu PC y leé `docs/INSTALAR_HOSTINGER.html` o `.md`.
2. Creá una base MySQL vacía y exclusiva para SENUBIA en hPanel.
3. Usá un dominio/subdominio con HTTPS. En Hostinger seleccioná PHP 8.2 o superior y activá PDO MySQL, cURL, OpenSSL y Fileinfo.
4. Copiá **el contenido de `public/`** dentro del directorio público del sitio, habitualmente `public_html/`.
5. Copiá `app/`, `database/` y `storage/` al directorio padre de `public_html/`. Deben quedar como carpetas hermanas. Los datos privados no deben ser públicos.
6. Abrí `https://tu-dominio/install/`. El asistente comprobará requisitos y pedirá la clave privada que viene en `storage/setup.key`, las credenciales de MySQL, la URL definitiva y tus datos de SuperAdmin.
7. Finalizá el asistente. El instalador genera la configuración, crea las tablas y se bloquea.
8. Iniciá sesión, creá las instituciones, configurá los precios de los planes y asigná una suscripción inicial.
9. Seleccioná cada institución y creá a su administrador desde Usuarios y roles.
10. Configurá tus cuentas para suscripciones y, por separado, las cuentas de cada institución para sus alumnos.

**No subas el ZIP entero a una carpeta pública ni dejes el ZIP descargable en el servidor.** Usá solamente la distribución de carpetas anterior. Retirá `public_html/install/` después de instalar y guardá una copia privada de `storage/config.php`, la base y los documentos.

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
