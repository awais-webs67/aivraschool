# Backups and clean-up

Everything runs from the one cron entry (`* * * * * php artisan schedule:run`).

| When (server time) | What |
|---|---|
| Every night 02:15 (`BACKUP_TIME`) | Database backup |
| Sunday 03:00 (`BACKUP_FILES_DAY`) | Uploaded files (logos, photos, documents, paper pictures) |
| Every night 04:10 | Clean-up |

Super Admin → **System** shows the last backups, their size and SHA-256 checksum, a red warning when
there is no good database backup in the last 26 hours, and buttons to back up or clean up now.
A failed backup (or failed off-server copy) emails every Super Admin (or `BACKUP_NOTIFY`, comma separated).

## What a backup does
1. Writes the database as SQL (gzip) from **one consistent snapshot** (InnoDB), so a backup taken
   while schools work is a single moment in time. Sessions and cache are left out.
2. **Reads it back** to the end (it must unzip and end with `-- End of AivraSol backup`); a zip of
   files is checked with `ZipArchive::CHECKCONS`.
3. **Encrypts** it when `BACKUP_PASSWORD` is set (libsodium XChaCha20-Poly1305 secretstream, key from
   the password with Argon2id). A changed or cut-off file is refused when decrypted.
4. Keeps it in `storage/app/backups` (files `0600`, never served by the web server, not in git).
5. Copies it **off the server** when `BACKUP_OFFSITE_DISK=offsite`, and checks the copy's size.
6. Removes old ones: keeps the newest of each of the last 7 days, 4 weeks and 6 months
   (`BACKUP_KEEP_DAILY`, `_WEEKLY`, `_MONTHLY`), here and off the server.

Only one backup runs at a time.

## Set up (production)
```
BACKUP_PASSWORD="a long passphrase kept in your password manager"
BACKUP_OFFSITE_DISK=offsite
BACKUP_S3_KEY=...
BACKUP_S3_SECRET=...
BACKUP_S3_BUCKET=aivrasol-backups
BACKUP_S3_ENDPOINT=https://<account>.r2.cloudflarestorage.com   # R2 / B2 / Wasabi / Spaces; empty for AWS
BACKUP_S3_REGION=auto                                             # e.g. us-east-1 on AWS
```
Use a bucket that only this app's key can write to, ideally with object lock / versioning, so a
hacked server can't delete old backups. **Without the password a backup can't be restored**: keep
it outside the server too.

## Restore
1. Download a backup (System page, or from the bucket).
2. If it ends in `.enc`: `php artisan skooline:backup-decrypt aivrasol-db-….sql.gz.enc`
   (asks for the password unless `BACKUP_PASSWORD` is set) → `.sql.gz`.
3. Create an empty database and import: phpMyAdmin → Import, or `gunzip < file.sql.gz | mysql dbname`.
4. Files: unzip into `storage/` (the zip holds `app/public/…` and `app/private/…`).

Tested: a MariaDB backup restored into an empty database gives the same row count in every
table, with Urdu text byte for byte.

## Commands
- `php artisan skooline:backup` (add `--files` for uploaded files)
- `php artisan skooline:backup-decrypt file.enc --out=file.sql.gz`
- `php artisan skooline:cleanup --dry-run` shows what would be removed

## Clean-up removes
- Activity log rows older than `CLEANUP_ACTIVITY_LOG_DAYS` (730)
- Password-reset links older than a day; expired sessions and cache rows
- Failed jobs older than 30 days; finished job batches older than 7 days
- Records of removed or failed backups older than 180 days; half-written backup files
- Question paper pictures (older than 2 days) that no question, option, answer or instructions use

It never touches school records (students, attendance, fees, marks…). Deletes run in batches of
2,000 so tables stay usable.

## Attendance and other large tables
At 500 schools × 2,000 students the load test (docs/SCALE_REPORT.md) stayed fast with the existing
indexes, so attendance is not archived or partitioned. Revisit when one table passes ~100 million rows.
