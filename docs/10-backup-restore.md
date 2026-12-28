# Backups and restoring

- **What:** the whole database, every night at 03:00 (Yerevan), kept 30 days in
  the Railway bucket (`db/production/YYYY-MM-DD_HHMMSS.sql.gz`, name in UTC).
- **Not included:** uploaded pictures. They live on the `restaurant-hub-volume`
  disk, which this backup doesn't cover. (On 2026-12-28 no picture in the
  production database pointed to an uploaded file.)
- **At most a day is lost:** anything saved after the last backup is gone.
- Sentry emails the owner if a backup fails or doesn't run.

## Restoring production

This replaces **everything** in the database. Do it only when the data is really
damaged, and after the owner agrees.

1. Open a shell in the running app: `railway ssh -s restaurant-hub -e production`
2. Keep a copy of the current state, even if it is damaged:
   `php artisan app:backup-database`
3. List the backups: `php artisan app:restore-database`
4. Restore the one from **before** the problem (`latest` is now the copy from
   step 2): `php artisan app:restore-database db/production/<file>.sql.gz`
   It shows the target database and asks before changing anything.
5. If the backup is older than the running release: `php artisan migrate --force`
6. Check `/api/health`, sign in, open one restaurant's menu and scan a table code.

## Practice runs

Restore into a separate local database, never into `restaurant_hub`: set
`DB_DATABASE` to a new empty database and the `BACKUP_*` variables from
production, then `php artisan app:restore-database latest --env-dir=production`.
Drop the database afterwards: it holds real accounts.

| Date | Backup | Result |
|---|---|---|
| 2026-12-28 | 2026-12-27 23:00 UTC | Local restore in 11 s: 34 tables, 355 rows, all values match live. Menus and all 16 table codes worked. Found and fixed: times shifted when the server wasn't on UTC. The steps on Railway itself were not practised. |
