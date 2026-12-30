# SENUBIA 0.2.27 — Suscripciones recurrentes

## Diseño
- Se conservan los planes de alumnos, precios y transferencias. La migración 027-billing copia **solo** el ciclo existente a la tabla de ciclos, sin completar importes desconocidos. En SuperAdmin pueden publicarse 1, 3, 6 y 12 meses con precio, moneda y descuento explícitos. Las suscripciones ya autorizadas conservan su monto y ciclo.
- El plan de Mercado Pago puede sincronizarse desde cada ciclo por `POST /preapproval_plan` y `PUT /preapproval_plan/{id}`. Esto no crea débitos.
- El checkout individual se genera por `POST /preapproval` **sin plan API asociado**, en estado pendiente, pasando monto, moneda ARS, frecuencia, referencia local e email del pagador. Es intencional: la documentación vigente indica que el flujo con plan asociado fuerza `authorized`, mientras que el flujo pendiente sin plan permite consentimiento exclusivamente en el checkout oficial de Mercado Pago. Nunca se captura tarjeta en SENUBIA ni se autoriza una suscripción pendiente con credenciales del vendedor.
- Las operaciones ambiguas quedan reservadas con referencia única y sólo se recuperan buscando el contrato por esa referencia. No se repiten POST inciertos.
- El regreso desde el checkout no activa nada. Los cobros se verifican consultando `GET /preapproval/{id}`, `GET /authorized_payments/search?preapproval_id=...`, `GET /authorized_payments/{id}` y `GET /v1/payments/{id}`. Se valida vínculo, importe, moneda, entorno y estado aprobado. Una factura `processed` por sí sola no acredita.
- Webhook HTTPS distingue entornos, firma HMAC de `data.id`, request ID y timestamp, y deduplica por evento y factura. Los eventos verifican el recurso en API. Los fallos retornan 503 para reintento controlado; tras 8 intentos se requiere revisar la operación. Se conserva la revisión de transferencias y compatibilidad de consulta de órdenes antiguas de un solo pago, sin utilizarlas para nuevas suscripciones.
- Estados de autorización, pago y cobertura son independientes. Cancelar/pausar detiene débitos futuros y conserva períodos abonados; solo un pago efectivamente verificado permite extender el período. Los reembolsos y contracargos se registran y revisan la cobertura que ese cobro otorgó.
- En prueba se exige credencial diferenciada y comprador de la cuenta de prueba y nunca se acredita una institución ni se registran ingresos reales. MP Argentina admite ARS para suscripciones; para otras monedas se mantiene transferencia y la moneda explícita.

## Configuración
1. SuperAdmin → Suscripciones y planes: configurar precios por ciclo (no se alteran los importes existentes).
2. SuperAdmin → Integraciones → Cobros de SENUBIA: seleccionar Producción o Prueba y completar Public Key, Access Token y secreto de Webhooks; Application ID y Client ID/Secret son campos separados opcionales para integraciones que los requieran. Se cifran servidores y solo se retornan indicadores de configuración.
3. Registrar la URL de webhook mostrada para cada entorno en Mercado Pago Developers → aplicación de Suscripciones, eventos Planes y suscripciones y Pagos. Validar con consulta de solo lectura. Un 403 del proveedor requiere comprobar datos verificados del vendedor, habilitación y credenciales de la aplicación de Suscripciones; no cambiar a Orders.
4. Para el entorno de ensayo, utilizar credencial de vendedor de prueba verificable y email del comprador de prueba de Mercado Pago; no usar tarjetas/cuentas reales. No habilitar producción hasta superar pruebas de integración de ese entorno.
5. Configurar tarea de cron diaria bajo el usuario del hosting:
   `php ~/domains/senubia.com.ar/app/cron/subscriptions-reconcile.php`
   Solo consulta contratos/facturas existentes y genera avisos internos; no inicia pagos ni nuevos contratos. Se requiere que los archivos scripts estén fuera de public_html.
6. La migración se ejecuta de forma idempotente y con mutex al cargar app/payments.php; no reemplazar storage ni credenciales existentes durante actualización.

## Referencias oficiales consultadas
- https://www.mercadopago.com.ar/developers/es/docs/subscriptions/integration-configuration/subscription-no-associated-plan/pending-payments
- https://www.mercadopago.com.ar/developers/es/reference/online-payments/subscriptions/create-preapproval-plan/post
- https://www.mercadopago.com.ar/developers/es/docs/subscriptions/subscription-management
- https://www.mercadopago.com.ar/developers/es/reference/online-payments/subscriptions/authorized-payment-search/get
- https://www.mercadopago.com.ar/developers/es/docs/subscriptions/subscription-notifications
- https://www.mercadopago.com.ar/developers/es/docs/subscriptions/additional-content/your-integrations/notifications/webhooks
- https://www.mercadopago.com.ar/developers/es/docs/subscriptions/additional-content/your-integrations/credentials

## Pruebas
`php tests/mp_subscriptions_test.php` cubre payload de cuatro ciclos, importes/descuentos, aislamiento de identificadores/entornos, estados y fechas, firmas de webhook, replays e integridad de la factura y del pago con datos sintéticos. No es un test de pago real del proveedor; sin credenciales configuradas no se pudo ejecutar checkout de prueba con Mercado Pago, ni resolver/vincular webhooks de la aplicación externa.

`php tests/mp_subscriptions_db_test.php /ruta/qa/storage/config.php nombre_db_qa`: integración de lógica y SQL real exclusivamente con tablas temporales de una base QA (el nombre debe coincidir exactamente con el argumento y contener qa/test/fixture). El proveedor se reemplaza por fixtures en memoria; no existe función HTTP en la prueba. Resultado verificado: 21 pruebas SQL, 27 respuestas mock, 0 solicitudes HTTP, 0 cobros y 0 escrituras permanentes. Incluye factura aprobada/rechazada, renovación, reintegro, firma, doble entrega de webhook, factura duplicada, reintento tras monto incorrecto, separación del entorno prueba y aviso deduplicado a administradores/contables de una suscripción manual. No sustituye la validación de credenciales reales ni pruebas de checkout en el entorno de prueba oficial.
