# NETWORLD QR Personal

[Español](../README.md) · [Releases](https://github.com/networldcu/networld-qr/releases) · [Apache 2.0](../LICENSE)

Host QR codes, short links, pages and campaigns for a small group. The interface is in Spanish. Each account has independent permissions and quotas. This is beta software.

## Install

1. Use a dedicated HTTPS site and an empty MariaDB database. PHP 8.1+ needs PDO MySQL, Ctype, OpenSSL, Fileinfo and mbstring. PHP 8.4 was tested. No Composer or shell access is required.
2. Check the ZIP against its matching SHA-256 file. Extract it outside the web root. Point the web server exclusively at public/. On HestiaCP use the custom document root. Apache needs mod_rewrite and .htaccess support. With Nginx, enable PHP-FPM and route missing paths to /index.php using the example in the Spanish guide.
3. Allow PHP to write to the project root during setup and to storage/ and public/uploads/brand/. Visit the site. Copy the private code from storage/instalacion.txt using your hosting file manager. Enter it in the wizard, configure the database and create the first administrator. Keep .env and APP_KEY private and backed up.
4. Configure mail and legal documents. Use Administración → Usuarios y permisos to create accounts. Public registration is off by default. Blank quotas mean unlimited access. Zero blocks additional usage. Administrators have global access.

## Maintenance

Schedule php cron/purge-analytics.php daily as the site owner. Use Administración → Actualizaciones to check GitHub manually. This sends the server IP to GitHub and needs outbound HTTPS and allow_url_fopen. Beta installations include prereleases. Stable installations only check stable releases.

Read release notes and verify the checksum before updating. Stop writes and back up the database and files. Replace code while retaining .env, storage/ and public/uploads/. For upgrades from Personal beta.3, stop traffic and scheduled tasks, back up files and data, then import only database/migrations/002_security.sql before replacing code. Existing verification links expire on upgrade. Users with pending signups should request a new link. Fresh installs apply both scripts automatically. Remove web server write access to the project root afterwards. Keep storage/ and public/uploads/brand/ writable. Test login and redirects. To roll back, restore the matching file and database backups together.

Before removal, archive the data, stop scheduled jobs and disable the site. Dynamic codes and short links need their original URLs to keep working. Report security issues privately to the maintainer. Never include passwords or customer data in issues.
