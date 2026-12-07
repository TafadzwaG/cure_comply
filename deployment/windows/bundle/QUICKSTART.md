# Cure Compliance office server - 0.2.0

## Set up the server once

1. On the dedicated Windows server, run **CureCompliance-Server-0.2.0-x64-Setup.exe**. Accept the Windows administrator prompt.
2. Check the suggested office IP address, enter your administrator name, email and password, and click **Install office server**.
3. Wait for **Installed**. Setup installs and configures MySQL, PHP, HTTPS, automatic services, the database and the scheduler.
4. Open **Cure Compliance Office Connection** on the server desktop. Give staff the **Office-Connection.cure-office** file and the desktop installer.

Use the server's office network address, for example `192.168.1.50`. Your network administrator should reserve this address in the router so it stays the same. The server's Windows network profile must be Private or Domain. No internet/router port forwarding is needed. Keep the server powered on; disable automatic sleep.

## Connect each staff computer

1. Run **CureCompliance-Desktop-0.2.0-x64-Setup.exe**.
2. Open Cure Compliance and click **Import office connection file**.
3. Choose the file supplied directly by your administrator, confirm the office address, and click **Connect**.
4. Sign in. The first administrator can create and activate the organization, then add staff accounts.

Staff computers need the desktop app only. They do not need MySQL, Workbench, XAMPP or certificate installation. This connection file trusts the office certificate within Cure Compliance; it does not change Windows or browser trust settings.

## Administrator notes

- This is a fresh-install package for 64-bit Windows. It does not upgrade or import an existing database. A detected existing installation or port conflict stops setup.
- Application, database, logs, recovery credentials and certificate files are under `C:\ProgramData\CureComplianceServer`. Keep the `recovery` folder private. Never distribute `.env`, database files or `server.key`.
- HTTPS uses port 8443, MySQL uses loopback port 33369, and PHP uses loopback ports 9091-9094. Only HTTPS is opened to the local subnet, on Private/Domain networks.
- Services are named `CureComplianceMySQL`, `CureCompliancePHP1` through `4`, and `CureComplianceWeb`. The scheduler runs once per minute.
- Email delivery requires your organization's SMTP settings in `app\.env`; it is disabled until configured. After changes, run the bundled PHP executable with `artisan config:cache` from the app folder.
- Arrange daily off-server backups of the database, uploaded documents, `.env`, certificates and recovery information. Backup scheduling and SMTP credentials cannot be inferred by this installer.
- The generated certificate lasts two years. Run `tools\Renew-OfficeCertificate.ps1` as Administrator before expiry, then distribute the new connection file to every desktop. The same tool can change the server address.
- If installation fails, newly registered services/tasks/firewall rules are removed, while data and logs are retained. Have an administrator inspect the folder before retrying; do not delete an existing database to bypass this check.
- To remove server services, uninstall **Cure Compliance Office Server** from Windows Installed Apps. All database files, documents, credentials, logs and installer files are preserved for recovery. Administrators can also use `tools\Remove-OfficeServices.ps1`. Keep the data folder until backups have been verified.

## Release validation

This installer is unsigned. A clean, elevated Windows-server installation and reboot test is required before production rollout. The development session can validate the bundled runtimes, database migrations, application login, connection security and installer compilation, but cannot validate privileged service registration on this computer.

The package includes MySQL Community Server, PHP, Caddy, WinSW and the Microsoft Visual C++ runtime. Runtime versions, download URLs and checksums are recorded in `runtime-sources.json`; bundled runtime license files are retained. Review the applicable redistribution terms before public distribution.
