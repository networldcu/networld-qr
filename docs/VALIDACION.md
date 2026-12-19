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

## Beta 4

Laboratorio aislado con PHP 8.4.27, MariaDB 11.8.9, correo local simulado y Chromium. Los datos de las pruebas eran ficticios.

- 110 archivos PHP y 20 JavaScript validados sintácticamente. Se ejecutaron tests/access.php, tests/releases.php y tests/security.php con 33 casos en total.
- Se instaló beta.3 con 24 tablas, se creó un QR y se registró un escaneo. Se importó 002_security.sql y se sustituyó el código. Se comprobó que .env quedó idéntico, el QR siguió redirigiendo y el contador mensual pasó de uno a dos.
- En instalación limpia se validaron el asistente, sus 29 tablas, bloqueo de reinstalación, inicio de sesión web y PWA, y diagnóstico de salud.
- Se probaron registro cerrado y abierto, campo trampa, reenvío, caducidad por sustitución, enlace de un solo uso y confirmación de contraseña. Se probó que el correo anterior se conserva hasta la confirmación, revocación de sesiones, recuperación de contraseña e inactividad.
- Se comprobó el acceso del titular al QR Wi-Fi y la ocultación en administración. Se validaron el bloqueo de edición ajena, los permisos de seguridad, campañas web y API, la cuota y la frecuencia de escaneos, bots agregados, enlaces cortos y suspensión y reactivación desde administración.
- Se simuló la indisponibilidad de scan_usage y se observó que el visitante siguió llegando a su destino. Se ejecutaron el diagnóstico de destinos y la limpieza con datos vencidos.
- Se comprobó la vista previa de creación, la consola CSP y el ancho a 390 px de pantallas de seguridad, correo y QR.

Pendientes del entorno real del operador quedan SMTP, Cloudflare, Nginx, Apache, permisos del hosting, una prueba en Android físico y la ejecución remota de Actions. No se ha realizado una auditoría externa, una prueba de carga ni validación en todas las versiones de MySQL y PHP.
