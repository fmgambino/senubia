# Historial de cambios

## 0.2.27-rc1 (30/12/2026)
- Calificaciones: media aritmética sin redondeo hacia arriba; definitiva con cuatro componentes y recuperación según promedio inicial. Notas 1–10, cero/vacío eliminan. Recuperación anual y equivalencia Aptitudes/Actitudes, exclusión de ceros históricos.
- Libreta docente: edición y eliminación por ID/revisión, nombres y períodos, permisos, auditoría, actualización de promedios y planilla, importación CSV/XLSX con vista previa.
- Suscripciones: API preapproval, planes recurrentes, conciliación de authorized_payments y webhooks firmados/idempotentes; cuatro ciclos y precios editables; transferencias y comprobantes conservados; entornos separados y secretos cifrados.
- Seguridad: CSRF, contexto institucional, transacciones de usuarios, revocación de sesiones, permisos de recursos y archivos, validación de URL/CSV, migraciones serializadas.
- PWA: caché estática por versión, actualización al volver a la app sin forzar recarga, exclusión de datos privados.
- Pruebas PHP, JS, MySQL/CGI aisladas y fixtures de proveedor. La validación contra el entorno oficial de Mercado Pago permanece pendiente de credenciales; no es una etiqueta final.

## 0.2.26
Base de producción anterior: revisión del flujo Orders e integraciones. Se preservan las operaciones históricas.
