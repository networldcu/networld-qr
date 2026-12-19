# NETWORLD QR Personal 1.0.0-beta.4

## Español

Beta de seguridad y mantenimiento. Actualiza desde Personal beta.3 con una copia de seguridad del código, la base de datos y la configuración. Detén escrituras e importa únicamente `database/migrations/002_security.sql` antes de activar el código nuevo. Conserva .env, APP_KEY, storage/ y public/uploads/. Las instalaciones nuevas usan el asistente web.

- Confirmación del correo antes de crear la contraseña y cambio de dirección en dos pasos.
- Suspensión efectiva de QR dinámicos y validación uniforme de destinos.
- Protección del contenido de QR Wi-Fi de otras cuentas en administración.
- Límites de sesión y actividad configurables en Administración → Seguridad.
- Conteo mensual, agregación de bots y limpieza de registros temporales.
- Restricciones de scripts en las páginas PHP y nuevas pruebas automatizadas.

Vuelve a iniciar sesión. Las altas pendientes de la versión anterior requieren un enlace nuevo. Consulta la [guía de actualización](https://github.com/networldcu/networld-qr/blob/v1.0.0-beta.4/docs/ACTUALIZAR-beta.4.md).

## English

Security and maintenance prerelease for Personal. Back up the site and database, pause writes and import only `database/migrations/002_security.sql` when upgrading from beta.3. Preserve .env, APP_KEY, storage/ and public/uploads/. Fresh installations use the web wizard.

This version improves signup and email confirmation, validates redirect destinations, enforces account suspension for dynamic QR codes and hides other users’ Wi-Fi payloads in the admin interface. It adds configurable session and activity limits, monthly counters, bot aggregation, cleanup and script restrictions on PHP pages.

Sign in again after upgrading. Pending signups need a fresh verification link.
