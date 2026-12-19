# Validación de NETWORLD QR Personal

Laboratorio aislado con PHP 8.4.27, MariaDB 11.8.9, correo local simulado y Chromium. Los datos de las pruebas eran ficticios.

- 110 archivos PHP y 20 JavaScript validados sintácticamente. Se ejecutaron tests/access.php, tests/releases.php y tests/security.php con 33 casos en total.
- En instalación limpia se validaron el asistente, sus 29 tablas, bloqueo de reinstalación, inicio de sesión web y PWA, y diagnóstico de salud.
- Se probaron registro cerrado y abierto, campo trampa, reenvío, caducidad por sustitución, enlace de un solo uso y confirmación de contraseña. Se probó que el correo anterior se conserva hasta la confirmación, revocación de sesiones, recuperación de contraseña e inactividad.
- Se comprobó el acceso del titular al QR Wi-Fi y la ocultación en administración. Se validaron el bloqueo de edición ajena, los permisos de seguridad, campañas web y API, la cuota y la frecuencia de escaneos, bots agregados, enlaces cortos y suspensión y reactivación desde administración.
- Se simuló la indisponibilidad de scan_usage y se observó que el visitante siguió llegando a su destino. Se ejecutaron el diagnóstico de destinos y la limpieza con datos vencidos.
- Se comprobó la vista previa de creación, la consola CSP y el ancho a 390 px de pantallas de seguridad, correo y QR.

Pendientes del entorno real del operador quedan SMTP, Cloudflare, Nginx, Apache, permisos del hosting, una prueba en Android físico y la ejecución remota de Actions. No se ha realizado una auditoría externa, una prueba de carga ni validación en todas las versiones de MySQL y PHP.
