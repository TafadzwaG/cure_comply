# Cure Compliance office server — Windows pilot 0.1.0

This release installs the existing Laravel/React application on one Windows office server and supplies a separate Electron desktop installer for each workstation. Workstations use HTTPS; they do not connect directly to MySQL. The server and LAN must remain available. Disconnected laptop editing and cloud synchronization are not included.

## What is packaged

- `CureCompliance-Desktop-0.1.0-x64-Setup.exe`: per-user desktop installer. Its connection wizard accepts an HTTPS server origin and verifies the server identity/protocol. Native printing and file save dialogs are available. External-origin links/popups are blocked in this pilot.
- `CureCompliance-Server-0.1.0.zip`: app code, compiled frontend/local fonts, locked production PHP dependencies, installation/backup scripts, and a SHA-256 file manifest. No developer `.env`, live database, uploaded customer documents, demo database, logs, or node_modules are included.
- The server package expects an administrator to install PHP/Apache/MySQL and provide the office TLS certificate. It is not a bundled XAMPP or MySQL installer.

This is an unsigned pilot. Obtain an organizational Windows code-signing certificate and build/sign the desktop installer before broad distribution. SHA-256 checks detect accidental corruption; they are not a substitute for publisher signatures or a trusted delivery channel.

## Server prerequisites

1. A supported Windows server/VM with reliable power, reserved IP/DNS name, and separate encrypted backup storage. Choose capacity based on concurrent users, file sizes, and load testing.
2. MySQL **8.4 LTS**, installed as an automatically starting service, listening only on `127.0.0.1` when on the same server as Laravel. Workbench is optional administration software. XAMPP includes MariaDB, which is not the release target.
3. PHP **8.4.x**, and Apache 2.4 configured to execute PHP (matching architecture and compatible thread-safe PHP module, or an appropriate FastCGI installation). `check-runtime.php` verifies CLI extensions. Set `memory_limit=512M` in the PHP configuration used by CLI workers and Apache; large PDF exports exceed the default 128 MB. Verify both runtimes use the required extensions. Do not expose a phpinfo page.
4. Apache `mod_ssl`, `mod_rewrite`, trusted office TLS certificate + private key for the actual hostname, and a correctly configured HTTPS listener. Install the issuing CA certificate into the Windows trust store on workstations through your normal IT process. Never bypass TLS validation.
5. A dedicated, empty MySQL database and application account. Create these in Workbench as a DBA; grant privileges only on this database. The installation/migration account needs schema privileges. Use a separate backup account with the privileges required by mysqldump. Do not grant application users global administrator privileges.
6. Office SMTP details if invitations, email notifications, or password-reset mail are needed. Until configured, the supplied `MAIL_MAILER=array` deliberately discards email. In-app records work, but email workflows must not be considered operational.

## Install the server

Extract the server archive to a staging folder. Verify its published SHA-256 against the `.sha256` file from your trusted release channel. Open an elevated PowerShell window. Example (adjust paths and hostname):

```powershell
.\tools\Install-OfficeServer.ps1 `
  -InstallRoot 'C:\CureCompliance\app' `
  -PhpExe 'C:\PHP84\php.exe' `
  -ServerUrl 'https://compliance.company.internal' `
  -Database 'cure_compliance' `
  -DatabaseUser 'cure_app'
```

The installer refuses a nonempty destination or database, verifies release-file hashes, prompts for the database account password without putting it on the command line, creates a new application encryption key, applies migrations, and prompts for the first administrator. It does not run `DatabaseSeeder`, the preset super-admin seeder, or demo data seeders. It does not contact or modify the existing live installation.

If installation fails, it stops. The partial application directory is intentionally retained for diagnosis; no automatic destructive rollback runs. Inspect the failed step and resume appropriate Artisan commands manually. Never run `migrate:fresh` or generate a new key on an existing installation. `office:initialize` refuses to run when any user already exists.

The app directory ACL permits Administrators/System full access and LocalService read/execute; only `storage` and `bootstrap/cache` grant LocalService modification. Configure Apache to run as LocalService, or deliberately adapt these ACLs for your dedicated service identity. The identity also needs read/execute access to Apache/PHP and read access to the TLS private key, with appropriate write access to Apache's own logs. Keep `.env`, private uploads, backups, and private keys outside the web document root.

Edit the generated `C:\CureCompliance\app\office-apache.conf`: supply your certificate/key paths. Include it from Apache's main configuration after PHP/SSL modules are enabled. Ensure `Listen 443` is defined once, remove unused/default public virtual hosts, and set the document root to `app/public` only. Validate with `httpd.exe -t`, install/start Apache as a Windows service, and configure recovery/restart on failure. The kit does not overwrite your Apache configuration or service settings.

Allow inbound TCP 443 only from the office subnet/VPN using Windows Firewall. Do not expose MySQL TCP 3306 to workstations or the internet. Reserve the server address and configure local DNS before clients are installed.

Configure SMTP in the installed `.env`, then run `php artisan config:cache`. Use the correct Laravel 12 mail settings (`MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, sender settings); check `config/mail.php`. Test invitations and password resets.

Register scheduled processing:

```powershell
.\tools\Register-OfficeScheduler.ps1 -AppPath 'C:\CureCompliance\app' -PhpExe 'C:\PHP84\php.exe'
```

This runs Laravel's existing queue drain and reminder schedules every minute as LocalService. Verify Task Scheduler history and `storage/logs`. Do not also install a second copy of this scheduler. Check that services and scheduled work start after a reboot without an interactive login.

## Install desktops

Run the desktop EXE on each Windows x64 workstation and enter the HTTPS origin, e.g. `https://compliance.company.internal`. The packaged app rejects plain HTTP, including loopback. Login and authorization remain handled by Laravel. Each Windows user has separate client settings and each server has separate session storage. Changing the server/reconnecting warns that unsaved work will be lost. Use **Cure Compliance → Server connection** to reconnect or change servers, and **Print** to print the current application window.

Sign in as the initial administrator and create/activate the organization and staff accounts through the existing UI. Content libraries are not seeded automatically; use the existing administration tools or explicitly review/import the required library seeders. Do not run the general demo seeder on a customer installation.

Email links open in the default browser in this pilot; a custom desktop deep-link protocol and external-link allowlist are not implemented. VPN is needed for staff outside the office. No sensitive documents are intentionally cached for disconnected use; ordinary browser caches and saved downloads still exist on workstations and are governed by workstation security controls.

## Backup and restore

Configure MySQL's `mysql_config_editor` login-path `cure-backup` for the Windows identity performing backups. Avoid passwords in command lines or scripts. For a coordinated snapshot, first disable the scheduler, wait for its current run/queue work to finish, run `php artisan down`, and wait for in-flight HTTP requests to finish. Stop other workers if configured. Then:

```powershell
.\tools\Backup-OfficeServer.ps1 `
  -AppPath 'C:\CureCompliance\app' `
  -BackupDirectory 'E:\CureComplianceBackups' `
  -MySqlDumpExe 'C:\Program Files\MySQL\MySQL Server 8.4\bin\mysqldump.exe'
```

The script requires maintenance mode and a disabled scheduler. It saves a SQL dump, all `storage/app` documents, `.env` (including the original application key), and the release manifest, with file checksums and restricted ACLs. These files are not encrypted by the script: use an encrypted backup volume and off-server protected copies. A `.env` backup is essential for recovery. Retention/off-site replication must be configured by IT; this pilot does not silently delete backups.

After checking the backup, run `php artisan up` and re-enable the scheduler. Schedule this coordinated maintenance workflow according to the customer's recovery targets. Do not claim a successful backup until a restore has been tested.

Restore onto an isolated replacement server: deploy the matching archived application release; import the SQL into a fresh database; restore the original `.env` and `documents` contents to `storage/app`; adjust only connection/URL settings as required; preserve `APP_KEY`; recreate the storage link/ACLs; run `config:cache` and `permission:cache-reset`. Validate login, permissions, document downloads, and exports before switching office DNS. The fresh-install script is intentionally not used on a restored database.

## Updates

This pilot uses administrator-controlled updates; automatic desktop/server updates are not enabled. Install a newer signed desktop installer over the existing app to preserve connection settings. For server releases: take and verify a coordinated backup; stop traffic/scheduler; deploy the reviewed release while preserving `.env` and `storage`; apply `php artisan migrate --force`; refresh caches; run acceptance checks; then restore service. A database-changing release must supply its own tested recovery plan. Restoring only old code is not a safe universal rollback after schema changes.

## Acceptance before production rollout

- Validate `/desktop/health` on HTTPS; it must identify `cure-compliance`, protocol 1, status `ready`.
- Test two real workstations simultaneously: login/logout, roles/tenant boundaries, concurrent record edits, uploads/downloads, printing, PDF/Excel export, and queued jobs.
- Disconnect internet while preserving LAN and check core screens and locally hosted fonts/assets. External SMTP/features require their configured connectivity.
- Disconnect LAN and restart the server; verify recovery and service/task startup.
- Test real SMTP invitations and password resets.
- Restore a backup to another server and compare documents/data.
- Verify installer signatures and update procedures before broad rollout.

## Developer build

```powershell
npm ci
npm run build
npm --prefix desktop ci
node desktop/node_modules/electron/install.js
npm --prefix desktop test
npm --prefix desktop run test:smoke
npm --prefix desktop run dist
php vendor/phpunit/phpunit/phpunit --filter DesktopServerTest
.\deployment\windows\Build-ServerPackage.ps1 -Version 0.1.0
```

Unpackaged development can explicitly enable `CURE_DESKTOP_ALLOW_LOOPBACK_HTTP=1` for localhost-only tests. This flag has no effect in a packaged release. Keep the workspace's existing `.env` and production credentials out of all release artifacts. The server package captures the current working tree, including uncommitted feature work; review that work before approving a production release.
