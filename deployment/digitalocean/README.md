# DigitalOcean deployment

Deploy the working application with production frontend assets, PHP 8.3, Caddy,
a database queue worker, and Laravel's scheduler. Never deploy the local `.env`,
SQLite databases, runtime uploads, or development artifacts.

Private uploads support Spaces by setting `PRIVATE_FILESYSTEM_DRIVER=s3` and
`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_DEFAULT_REGION`,
and `AWS_ENDPOINT`. For London Spaces, the endpoint is
`https://lon1.digitaloceanspaces.com`. Keep the bucket and uploaded objects private.
The application authorizes downloads before streaming files to the user.
Public images continue to use the server's public storage disk.

For managed MySQL, use its private network hostname and port 25060. Store the
downloaded CA certificate outside the web root and set `MYSQL_ATTR_SSL_CA` to
its absolute path. Restrict trusted sources to the application Droplet.

Use `APP_ENV=production`, `APP_DEBUG=false`, a newly generated `APP_KEY`,
`SESSION_SECURE_COOKIE=true`, and the HTTPS site URL. Run `php artisan migrate
--force`, then seed roles and library content explicitly. Do not run the default
DatabaseSeeder: it includes demo accounts with known passwords.

Run a persistent worker with `php artisan queue:work --queue=mail,default
--sleep=3 --tries=3 --timeout=300` and run `php artisan schedule:run` every minute.
Restart workers after each release. Keep the database queue's `retry_after`
greater than the worker timeout.

Provisioning status (2026-12-07):

- Project: CureCompliance (`9a9cbe62-920e-4403-961a-c8b9ccedcb8b`).
- Droplet: cure-compliance-web, `138.68.183.86`, London, 2 GB RAM / 50 GB disk.
- Managed MySQL: `d195b73d-3ad0-4628-8a49-ddcc60f93287`, London, MySQL 8.4.
- Database trusted sources: cure-compliance-web only.
- Live URL: https://cure-compliance.138-68-183-86.sslip.io
- Spaces: `cure-compliance-files-627240250`, London, private objects and bucket-scoped application key.
- Base monthly cost: Droplet $12 + managed MySQL $15.15 + Spaces $5 = $32.15, excluding taxes and usage overages.
- Fresh database migrated; roles and library content seeded without demo accounts.
- Initial administrator: `tafadzwagashirah@gmail.com`. Generated credentials are stored outside the repository in `C:\Users\tafad\.codex\deployment-secrets\cure-compliance\owner.json`.
- HTTPS, administrator login, database TLS, private object write/read, queue worker, and scheduler verified. Production debug is disabled; requests to `.env` return 404.
- Automated validation: 213 tests passed (2168 assertions), production frontend build passed, Composer audit found no advisories.

Email uses the existing `no-reply@privacycure.com` SMTP account on port 465 with
certificate verification enabled. A private worker on existing cPanel hosting
collects messages every minute over authenticated HTTPS, avoiding DigitalOcean's
SMTP port restriction. Additional monthly cost: $0. Existing cPanel hosting must
remain active. Resend domains and subscriptions were not changed.

Set `MAIL_MAILER=polling_smtp` and `MAIL_RELAY_SECRET` in the app environment. The
secret must match `/home/r0srrmaqmbxe/cure-smtp-relay/config.php` on cPanel. That
private file holds the SMTP credentials and the existing vendor autoloader path.
The worker is `smtp-poll-worker.php` in the same directory; cron uses `flock` to
prevent overlap and writes operational results to `worker.log`. Existing cron
entries were preserved. No public SMTP relay endpoint is active on cPanel.

`POST /internal/smtp-relay` requires a timestamped HMAC and rejects replayed
requests. Pending MIME messages are encrypted in `smtp_relay_messages`; payloads
are cleared after successful delivery. Claims have a three-minute lease, SMTP
failures retry after five minutes, with a five-attempt limit. Inspect rows with
`delivered_at IS NULL AND attempts >= 5` for failures; reset attempts and
available_at only after correcting the cause. The worker retains only message
IDs for deduplication. Delivery is at least once, so rare crash-related duplicates
remain possible. Do not rerun `test-live-mail.php` without approval to send email.

Live password-reset and queued notification tests reached the owner's Gmail inbox.
The production mail queue has no pending or failed jobs. Targeted relay,
password-reset, and notification tests pass (8 tests, 25 assertions).
