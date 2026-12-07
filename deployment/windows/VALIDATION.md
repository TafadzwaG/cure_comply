# Pilot validation — 25 November 2026

## Passed

- Full PHP test suite: **212 tests, 2,163 assertions** using PHP 8.4 and SQLite, with a 512 MB memory limit. This includes desktop readiness, pending migration detection, safe failure responses, initial administrator creation, and refusal to overwrite existing accounts.
- Five Node test groups: server URL validation, loopback-only development exception, origin restrictions, bounded/protocol-checked readiness responses, and config persistence/corruption recovery.
- Electron automated smoke: connection screen, rejection of insecure LAN URLs, successful connection, no Node/preload access in server-rendered pages, external-navigation blocking, saved settings, and unavailable-server recovery.
- Packaged Windows executable smoke: actual packaged EXE launches and rejects HTTP even when the development override is set.
- Isolated MySQL **8.4.13** integration: all **63 migrations** applied from an empty database; roles/permissions, an administrator, and multiple JSON lawful bases persisted successfully.
- Real Electron → Laravel → MySQL integration: readiness handshake, login, module launcher, and authenticated dashboard.
- Server staging package boots using its own production-only Composer dependencies; health and login return HTTP 200.
- Production Vite build includes local fonts; PHP formatting and deployment PowerShell parse/credential serialization checks pass.

Seven pre-existing HTML string assertions for Inertia component names failed under the installed dependency versions because JSON escaped the slashes. They were converted to Inertia component assertions without changing application behavior. The final full suite passes.

## Still requires the office environment

- Fresh server installation under the chosen Windows service identity; Apache/PHP configuration; TLS issuance/trust; DNS/firewall configuration; MySQL service restart/recovery.
- Multi-workstation acceptance, concurrent edits, real printers, real SMTP, network interruption and reboot testing.
- A coordinated backup/restore exercise with actual server paths and credentials. Backup and installation scripts were parsed and reviewed; they have not been executed on the separate office server.
- Publisher code signing. The generated desktop installer is **unsigned**, and automatic updates are not enabled in this pilot.

The live application and database were not migrated or deployed. MySQL integration used a separate disposable loopback-only server/database. Test results support a pilot installation, not a guarantee of zero defects or production readiness.
