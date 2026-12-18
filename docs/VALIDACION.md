# Validación de la beta 1

Pruebas locales con datos sintéticos en PHP 8.4.27, MariaDB 11.8.9 y Chromium headless.

- Se validaron 101 archivos PHP y 20 JavaScript. Las referencias de 85 rutas se resolvieron a métodos públicos.
- El asistente HTTP completó la autorización, conexión, instalación y creación del administrador. El esquema único contiene 24 tablas. Se verificó el cierre de /install, aceptación de documentos y diagnóstico.
- El registro cerrado bloqueó GET y POST. Con el registro abierto, una petición con rol y límites adicionales creó una cuenta normal pendiente con los valores definidos por el administrador. Se probó su activación manual.
- Se probó el alta manual, restricción de estadísticas en web y API, bloqueo de CSV y lotes, cuota de un QR estático, bloqueo de dinámicos, cuota ilimitada, modificación de permisos, suspensión, revocación, promoción y bloqueo de autoedición administrativa.
- Se comprobó el límite de enlaces, redirección de enlace corto y QR dinámico, personalización de color, informes y exportaciones CSV.
- Se probó el acceso al contenido de un QR por su titular y la denegación a otra cuenta. Se verificó la vista previa Wi-Fi en la PWA de Chromium y el ancho de las páginas principales a 390 px. Se revisó la pantalla de usuarios a 1366 px.
- Se ejecutaron la limpieza de estadísticas y la recuperación local del administrador en laboratorio.

## Pruebas recomendadas antes de ofrecer acceso externo

1. Ensayar una instalación independiente con HTTPS, el servidor web y PHP-FPM del entorno real. Verificar que .env, storage/ y database/ no son públicos.
2. Configurar el remitente y comprobar la recepción de correos, confirmación y recuperación de contraseña. El laboratorio usó un transporte de correo simulado.
3. Instalar en un Android real, abrir un QR impreso, descargar SVG y PDF y probar los dominios adicionales.
4. Comprobar campañas, lotes, publicación de páginas, consumo y restauración de respaldos con los datos de la instalación.
5. Revisar la política de privacidad, identidad, licencias y mecanismos para recibir incidencias antes de la distribución abierta.

La ejecución de las comprobaciones locales no incluye una auditoría externa, pruebas de carga ni la ejecución remota de GitHub Actions.

## Beta 2

Se comprobó la redirección desde la raíz, el reconocimiento de una clave anterior legible, el caso de archivo ilegible, la generación automática sin consola, el rechazo de un código incorrecto, la creación de la base por el asistente y el bloqueo incluso al apartar temporalmente el archivo .env de laboratorio. Se repitieron las pruebas web de cuentas, cuotas, registro, QR y PWA. Se utilizó MariaDB con permisos de creación restringidos a las bases de prueba.

## Beta 3

Se repitieron las pruebas de instalación y gestión de cuentas. La vista de actualizaciones se comprobó a 390 px. Se probaron el rechazo de usuarios sin rol de administrador y de formularios sin token CSRF. Las pruebas de tests/releases.php usan respuestas simuladas. La publicación real y la comprobación contra el repositorio público quedan pendientes.
