# Seguridad

Usa una instalación aislada para probar esta beta. Mantén HTTPS, APP_DEBUG=false y public/ como única raíz accesible. Comprueba que el proxy entrega la IP real en REMOTE_ADDR. El acceso y la recuperación comparten límites entre web y API. Comprueba los registros del servidor sin incluir contraseñas ni enlaces privados al comunicar incidencias.

Para informar de un problema, contacta por un canal privado con el mantenedor del repositorio. Indica la versión y el comportamiento observado usando datos de prueba. Evita incluir secretos, información personal, capturas de códigos Wi-Fi o copias de bases de datos en incidencias públicas.

## HestiaCP, Nginx y Apache

Configura ambos servidores para exponer únicamente public/. Después de instalar, limita la escritura de PHP a storage/ y public/uploads/brand/. El directorio de configuración y los archivos del programa deben ser de solo lectura para el proceso web. Evita permisos 777. Si PHP comparte usuario con el propietario del código, la separación de usuarios proporciona una protección adicional.

En Apache comprueba que mod_rewrite funciona y que las reglas de public/.htaccess y public/uploads/brand/.htaccess se aplican. Evita ejecutar scripts en rutas de carga. En Nginx, incorpora la regla de bloqueo antes de cualquier manejador PHP genérico cuando Nginx sirve directamente las cargas. Revisa que otra ubicación con ^~ no omita la regla.

~~~nginx
location ~* ^/uploads/.*\.(?:php[0-9]*|phtml|phar)(?:/|$) {
    return 404;
}
~~~

En HestiaCP usa una plantilla personalizada para el dominio y conserva la configuración existente de PHP-FPM o del proxy. Valida la sintaxis y prueba en el laboratorio antes de aplicar cambios. Evita pegar bloques duplicados o modificar plantillas globales.

## Comprobar la IP de origen

En Administración → Seguridad compara la dirección de la petición desde una red fija y otra móvil. Comprueba si coincide con la salida pública de cada red. PHP utiliza REMOTE_ADDR. En un esquema Nginx → Apache con RemoteIPHeader X-Real-IP, Nginx debe sobrescribir esa cabecera en el proxy efectivo. Verifica localmente las directivas y sus ubicaciones con el siguiente comando de lectura.

~~~sh
nginx -T 2>/dev/null | grep -Ei 'server_name|proxy_pass|proxy_set_header[[:space:]]+(X-Real-IP|X-Forwarded-For)|real_ip_header|set_real_ip_from'
~~~

La directiva esperada en el proxy que comunica con Apache es proxy_set_header X-Real-IP $remote_addr. Apache solo debe confiar en los emisores reales de esa cabecera. Restringe el puerto de backend al proxy. Si hay CDN, verifica sus rangos y que el tráfico efectivamente llegue por ella. No confíes en cabeceras del cliente desde PHP. Consulta [Nginx](https://nginx.org/en/docs/http/ngx_http_proxy_module.html#proxy_set_header) y [Apache](https://httpd.apache.org/docs/2.4/mod/mod_remoteip.html).

Los límites de analítica no sustituyen la protección de tráfico del servidor. Para sitios expuestos evalúa limit_req en el proxy tras comprobar la IP real y medir los picos de tráfico. Considera las redes con IP compartida. No incluyas tokens de verificación, consultas completas ni claves en registros de acceso compartidos. Usa HTTPS y revisa el acceso a copias de seguridad y registros.

La CSP de páginas servidas por el controlador PHP usa un nonce por respuesta para scripts en línea. Los estilos en línea siguen habilitados. Para la aplicación estática /app/ verifica por separado las cabeceras del servidor.
