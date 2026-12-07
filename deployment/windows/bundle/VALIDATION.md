# All-in-one Windows server release 0.2.0

Validated on 25 November 2026 using an isolated local test database and staging directories. No live database was changed.

## Passed

- Frontend production build with the smaller typography scale; body text is 15 px and normal small labels are 13 px. Visually inspected the application launcher and desktop connection window.
- Bundled PHP 8.4.28 extension checks, MySQL 8.4.13 initialization and configuration validation, Caddy 2.11.9 configuration validation, and WinSW 2.14.0 service XML parsing.
- All 63 application migrations against a fresh MySQL database using the generated application credentials.
- Automatic administrator creation through stdin; a second initialization attempt refused to overwrite the existing account.
- Real HTTPS health check using the generated office certificate and all four PHP FastCGI workers.
- Electron connection-file import, rejection of a different certificate, successful Laravel login, authenticated dashboard, saved certificate persistence, and automatic reconnection.
- Certificate hostname/expiry validation and refusal to fall back to normal certificate trust when a saved pin is invalid.
- Desktop policy tests and packaged Windows executable startup, including refusal of the development HTTP exception in production.
- PowerShell scripts parse in Windows PowerShell 5.1. Runtime downloads match the pinned hashes; the Microsoft runtime installer has a valid Microsoft signature.
- Windows desktop and server installers compiled; SHA-256 files accompany both deliverables.

## Still required before production rollout

The development session is not elevated. It cannot validate the actual server EXE's UAC path, service registration, service-account ACLs, firewall/task creation, installation failure rollback or uninstallation. Perform a clean elevated installation on a dedicated Windows test server, reboot it, connect from a second staff PC, and verify the scheduler and document upload/download flows. Test service removal while confirming that the database and documents are preserved.

The release is unsigned. It is a fresh-install pilot, not an upgrade/import tool. Configure the office network address reservation, SMTP delivery and off-server backups for the organization. The installer does not change router configuration or import an existing live database.

## Reproducing the portable test

Run `Test-PortableBundle.ps1` with a clean production `ApplicationStage` and the extracted MySQL runtime directory. This starts an isolated database on port 33370, HTTPS on 8444 and four PHP workers on 19091-19094, runs the integration test, and stops its processes. Retained test files remain under the ignored `deliverables/desktop` directory.

Build with `Build-BundledInstaller.ps1 -ApplicationStage <clean-production-app>`. Runtime versions and hashes are pinned in `runtime-sources.json`. The application staging directory must not contain `.env`, SQLite databases, uploads or local logs. Build dependencies are PowerShell 7, the Windows NSIS compiler, and the existing production app build tooling.
