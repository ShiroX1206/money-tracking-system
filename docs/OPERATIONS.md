# Local operations notes

## Database updates

For a new database, import `database/mts.sql`. For a database already in use, back it up first, update the app files, then apply `database/upgrade_topics_1_7.sql`. This script can be re-run; the foreign-key changes drop and re-add the same named constraints. Keep a copy of the SQL file used with each deployed app version; a future release should move these changes into numbered, tracked migrations.

## Backup and restore

Use MySQL's backup tools and store the backup away from the app folder. On Windows, enter the MySQL password when prompted:

```powershell
mysqldump -h 127.0.0.1 -u root -p money_tracking_system > mts-backup.sql
```

Restore only into an empty database or a separate recovery database, then check that the tables and recent records are present before switching the app to it:

```powershell
mysql -h 127.0.0.1 -u root -p money_tracking_system < mts-backup.sql
```

Test backups periodically. A backup that has never been restored is not a proven recovery copy.

## Before a shared or public deployment

- Use a dedicated MySQL account with only the permissions the app needs; do not use the root account.
- Put the site behind HTTPS, configure secure cookies at the trusted reverse proxy, and use strong secrets outside the repository. When TLS terminates at a trusted proxy, set `MTS_TRUST_PROXY=1` so the app can read `X-Forwarded-Proto` and mark the session cookie `Secure`.
- Configure request rate limits, production error logging, monitoring and retention before real users enter financial records.
- Review the privacy notice and data-handling choices with the project owner and a qualified reviewer; this educational starter is not a legal compliance guarantee.
- Centralize PHP session storage before running more than one web replica. Keep the worker single-instance or rely on its database row locking.
- Use the included health endpoint and verify database backups before rolling out schema changes.
