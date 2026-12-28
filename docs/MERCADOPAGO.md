# Mercado Pago y transferencias

## Dos destinatarios diferentes

| Configuración | Quién la administra | Qué cobra | Credenciales |
|---|---|---|---|
| Cobros de SENUBIA | SuperAdmin | Suscripciones del servicio | De Electrónica Gambino / titular de SENUBIA |
| Medios de cobro institucionales | Administrador o Contable de cada institución | Cuotas de alumnos | Propias de la institución |

La aplicación identifica al receptor en cada operación y usa exclusivamente sus cuentas. No se realiza split de pagos ni se cobra comisión de plataforma sobre cuotas en esta versión.

## Transferencia

1. Registrar banco/billetera, titular, CBU/CVU de 22 dígitos, alias y logo PNG/JPG/WEBP.
2. El pagador crea una operación y elige una cuenta activa del receptor.
3. Adjunta su comprobante PDF o imagen.
4. La operación pasa a “En revisión”. El comprobante por sí solo no activa la suscripción ni cancela la cuota.
5. El receptor verifica el ingreso fuera de SENUBIA y aprueba o rechaza con observación.
6. La aprobación queda auditada y activa el período de suscripción o registra el pago de cuota.

La revisión de una suscripción solo corresponde al SuperAdmin. La revisión de cuotas corresponde a Administración/Contabilidad de la institución.

## Mercado Pago: configuración

Esta entrega usa **Checkout Pro vía Preferences API**. La documentación oficial indica que continúa soportada, aunque para nuevas funcionalidades recomienda Orders API. Se eligió el flujo Preferences por su circuito de pago y consulta bien documentado; no se presenta como implementación de Orders.

1. Crear una aplicación de Mercado Pago apropiada para Checkout Pro vía Preferences.
2. Para el piloto utilizar credenciales y cuentas de prueba según las instrucciones del proveedor.
3. Copiar el Access Token al formulario del receptor correspondiente. Nunca colocarlo en JavaScript, repositorios o correos.
4. En Webhooks habilitar eventos de **Pagos** y pegar la URL que muestra SENUBIA para ese receptor. Usar la URL HTTPS completa, incluido el parámetro `owner`.
5. Copiar el secreto de firma al formulario y habilitar Mercado Pago.
6. Crear una operación desde Mi suscripción o desde Cuotas y abrir el checkout.
7. Confirmar que la notificación puede ingresar por HTTPS y que la operación queda pagada en SENUBIA.
8. Si la notificación no llega, consultar el número de pago desde la operación. Esta consulta también valida el pago en el servidor.

Los campos de credenciales quedan vacíos al volver a abrir la configuración; guardarlos vacíos conserva los valores actuales. Para desactivar los cobros, desmarcar “Habilitar Mercado Pago”. Los secretos se cifran con OpenSSL AES-256-GCM; la clave permanece en la configuración privada.

## Confirmación

- SENUBIA obtiene el estado real desde la API de Mercado Pago con el token del receptor.
- Verifica referencia externa, importe y moneda ARS.
- Solo considera pagado un resultado `approved`.
- El retorno del navegador no se acepta como prueba de pago.
- Los Webhooks requieren firma válida y fecha reciente. Las solicitudes incompletas o sin firma se rechazan.
- Los pagos se procesan con bloqueo transaccional y un identificador único de pago para evitar activar dos veces la misma operación.

## Límites de esta versión

No se probaron cobros con las credenciales del usuario porque no fueron proporcionadas. No se ejecutaron cobros reales, no se validó la recepción de Webhooks en Hostinger y no se homologó esta integración. Esto debe hacerse antes de cobrar a terceros.

No se automatizan reembolsos, contracargos, conciliación del saldo de Mercado Pago, OAuth ni débitos recurrentes. Las suscripciones se renuevan pagando cada período. Un cambio de plan comienza un nuevo período desde la fecha de confirmación; no se calcula prorrateo. Renovar el mismo plan vigente añade el período al vencimiento actual.

## Referencias oficiales

- https://www.mercadopago.com.ar/developers/es/reference/online-payments/checkout-pro-orders/overview
- https://www.mercadopago.com.ar/developers/es/docs/checkout-pro-preferences/payment-notifications
- https://www.mercadopago.com.ar/developers/es/reference/online-payments/checkout-pro-preferences/get-preference/get
- https://www.mercadopago.com.ar/mp/logo-oficial

Logo distribuido desde el CDN oficial de Mercado Pago: `https://http2.mlstatic.com/frontend-assets/mp-web-navigation/ui-navigation/6.8.2/mercadopago/logo__large.png`. La marca corresponde a su titular.
