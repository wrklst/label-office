# Deployment

How to run Label Office on a production server. The steps are shown for a plain Ubuntu server and for Laravel Forge; any host that runs a Laravel application works the same way.

## What a production server needs

1. A web server (nginx or Caddy) with PHP-FPM, pointing at the `public` folder.
2. A database and Redis.
3. HTTPS. Sign-in with passkeys does not work without it.
4. A process manager that keeps **Horizon** running.
5. A **cron** entry for the scheduler.
6. Working **mail**.
7. **ffmpeg**, if audio should be playable.
8. **Backups** of the database, the files and the `.env` file.
9. **Outbound HTTPS** to `api.frankfurter.dev` (exchange rates) and to the services the labels connect.

`APP_URL` in `.env` must carry the exact address the site is opened at: the application answers to that host only.

The settings behind each of these are explained in [Configuration](03-configuration.md).

## First deployment

```sh
git clone https://github.com/wrklst/label-office.git /var/www/label-office
cd /var/www/label-office
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
# now edit .env: APP_ENV=production, APP_DEBUG=false, APP_URL, database, mail, Redis, storage
npm ci && npm run build
php artisan migrate --force
php artisan storage:link
php artisan optimize
php artisan royalties:create-user you@example.com --name="Your Name"
```

The web server user needs write access to `storage` and `bootstrap/cache`.

### nginx

```nginx
server {
    listen 443 ssl http2;
    server_name royalties.example.com;
    root /var/www/label-office/public;
    index index.php;

    client_max_body_size 1024m;   # audio masters

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 900;  # delivery packages take minutes
    }
}
```

### Horizon under Supervisor

`/etc/supervisor/conf.d/label-office-horizon.conf`:

```ini
[program:label-office-horizon]
process_name=%(program_name)s
command=php /var/www/label-office/artisan horizon
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/label-office/storage/logs/horizon.log
stopwaitsecs=3600
```

```sh
sudo supervisorctl reread && sudo supervisorctl update
```

### Cron

```
* * * * * cd /var/www/label-office && php artisan schedule:run >> /dev/null 2>&1
```

## Laravel Forge

1. Create the site with the repository connected and the web directory `/public`.
2. Set the site's PHP version to one that has all extensions from [Installation](02-installation.md).
3. Fill in the environment in the site's **Environment** tab.
4. Under **Processes** add a daemon with the command `php artisan horizon`, running in the site directory.
5. Under **Scheduler** add the job `php artisan schedule:run`, every minute.
6. Use this deploy script:

```sh
$CREATE_RELEASE()

cd $FORGE_RELEASE_DIRECTORY

$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci || npm install
npm run build
$FORGE_PHP artisan optimize
$FORGE_PHP artisan storage:link
$FORGE_PHP artisan migrate --force

$ACTIVATE_RELEASE()

$RESTART_QUEUES()

$FORGE_PHP artisan royalties:reset-code-cache
```

The last line has the web server forget the PHP code it has compiled (OPcache). Do not leave it out: Forge puts every deployment into a folder of its own, and a server set up with `opcache.validate_timestamps=0` keeps the compiled code of every earlier folder for good. After a few dozen deployments that cache is full, the newest version no longer fits into it, and PHP compiles the application anew on every request: on one server starting it took 140 milliseconds instead of 8, for every page and every image. Nothing reports this; the site only gets slower.

Sites that share one PHP-FPM share its cache, so one site that deploys this way without emptying the cache fills it for all of them. For a site that is not Label Office, this line at the end of its deploy script does the same:

```sh
( flock -w 10 9 || exit 1; sudo -S service $FORGE_PHP_FPM reload ) 9>/tmp/fpmlock
```

If Horizon still runs old code after a deployment, add `$FORGE_PHP artisan horizon:terminate` as the last line.

With this deploy script Forge puts each version in place itself, so the updater under **Settings → Updates** is switched off there: update by deploying.

7. Create the first account over SSH:

```sh
cd ~/royalties.example.com/current
php artisan royalties:create-user you@example.com --name="Your Name"
```

> **Note:** A Forge server often has several PHP versions. If `php artisan` fails with "could not find driver" or "Class DOMDocument not found", the command line uses a version without the needed extensions. Call the right one explicitly, for example `php8.4 artisan …`.

## Moving an existing installation to a new server

1. **Files.** If they are on the old server's disk, either copy `storage/app/private` to the same place on the new server, or move them into a bucket first with `php artisan royalties:move-files --to=s3` and give the new server the same bucket settings.
2. **Database.** Install the application on the new server and run the migrations, so the tables exist. Then copy the data only, leaving out sessions, cache and queue tables:

```sh
mysqldump --no-create-info --complete-insert --single-transaction \
  --ignore-table=old_db.migrations --ignore-table=old_db.sessions \
  --ignore-table=old_db.cache --ignore-table=old_db.cache_locks \
  --ignore-table=old_db.jobs --ignore-table=old_db.job_batches \
  --ignore-table=old_db.failed_jobs --ignore-table=old_db.login_codes \
  --ignore-table=old_db.password_reset_tokens \
  old_db > data.sql

mysql new_db < data.sql
```

3. **Application key.** Copy `APP_KEY` from the old `.env`. Without it the stored Bandcamp, DataForSEO and AI service credentials and a file storage set in the interface cannot be decrypted and have to be entered again, and every API token and connected app stops working; see [API and MCP server](53-api-and-mcp.md#for-whoever-runs-the-server).
4. **Passkeys** are bound to the address they were registered on. On a new domain they have to be registered again; sign in with a code or password first.
5. Compare a few figures (number of transactions, a period total) between old and new before switching over.

## Backups

Back up three things, and test restoring them:

| What     | How                                                                                            |
| -------- | ---------------------------------------------------------------------------------------------- |
| Database | The nightly backup below, or a daily dump (`mysqldump`) kept off the server                    |
| Files    | The nightly backup below, or copy `storage/app/private` and the bucket somewhere else yourself |
| `.env`   | Yourself, once and after every change. It holds `APP_KEY`, and it is never part of a backup.   |

Audio masters are the one thing that cannot be recreated from anywhere else. If the files are on the server's own disk, a disk failure without a backup loses them.

### The nightly backup

With an S3-compatible bucket connected, the application backs itself up every night. Everything about it is set by the installation's admin under **Settings → Backups**; nothing of it is in the environment file. Without a bucket there is no backup, and the page says so.

A backup is a folder under `backups/` in the bucket, for example `backups/2026-11-24-020000-daily`. It holds:

- the database as a packed dump (`database.sql.gz`; for SQLite a copy of the file, `database.sqlite.gz`),
- the files that are new or changed since the backup before it, from `storage/app/private` and from the bucket for files. The first backup holds all of them. Two kinds of files are left out, because they are made from files that are in the backup: the reduced copies of images (the folders `thumbs`), which are made again when they are asked for, and the ZIPs packed for download links. On a server that never had them, a download link from before the backup has nothing to hand out: stop it and make a new one.
- `manifest.json`, the list of every file there was that night and which backup holds it.

**Settings → Backups** has four parts:

| Part                          | What it does                                                                                                                    |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| **Last backup**               | What the last run did, or why it failed. **Back up now** has the scheduler make one within a minute.                            |
| **Schedule and what is kept** | **Make a backup every night**, the hour **At** (server time, 02:00 unless changed), and how many backups of each tier are kept. |
| **Where backups go**          | The bucket for files, or **Connect a bucket for backups**. The bucket is tested before it is used.                              |
| **Backups in the bucket**     | Every backup with its number of files and how many of them were new or changed, and **Restore** to put one back.                |

**Where it goes.** Into the bucket for files (the one from **Settings → Connections** or the `AWS_…` settings), unless the backups have their own. Their own bucket is not required, but it is the better choice: a backup beside the files is lost with them when the bucket or its access key is. Backups made before a change of bucket stay in the old one and are no longer listed or cleaned up.

**What is kept.** Each backup has a tier: the first of a year is yearly, the first of a month monthly, the first of a week (from Monday) weekly, every other one daily. After each backup the older ones of each tier are deleted:

| Tier    | Kept unless changed |
| ------- | ------------------- |
| Daily   | 6                   |
| Weekly  | 3                   |
| Monthly | 11                  |
| Yearly  | 7                   |

Deleting a backup removes its dump and its list. A file it holds stays for as long as a kept backup still needs it, so every kept backup remains complete.

**Putting a backup back.** **Restore** beside a backup under **Settings → Backups** opens a dialog that says what will be replaced and asks you to type the name of the backup; only then is it put back, within a minute. On the server `royalties:restore-backup` does the same.

```sh
php artisan royalties:backup --list
php artisan royalties:restore-backup 2026-11-24-020000-daily
```

It puts every file of the backup back where it was, on the server or in the bucket for files, and leaves a file alone that is there already. Then it replaces the whole database with the one from the backup and brings it to the installed version. Everything entered since the backup is gone, and everyone signs in again with their account as it was then. What the installation knows about its buckets, and the settings of this page, stay as they are now. The database as it was before is kept in `storage/app/update-backups`.

**On a new server.** A backup also brings an installation back on a server that never had it:

1. Install the application in the same version or a newer one than the one that made the backup, see [Installation](02-installation.md).
2. Put the `APP_KEY` of the old installation into `.env` before anything else. A backup made with another key is refused and the database is left as it was: stored credentials and two-factor secrets could not be read with a new key.
3. Create a first account with `royalties:create-user`, sign in and connect the bucket that holds the backups: as the bucket for files under **Settings → Connections** if it was that, or under **Settings → Backups** if the backups have their own. If files were kept in a bucket, connect a bucket for files as well; the backup's files are put back into it.
4. Choose the backup under **Settings → Backups** and **Restore** it.

**Only looking into a backup.** `royalties:assemble-backup` puts one together in an empty folder on the server instead: the dump, and under `files/` every file as it was that night. It changes nothing of the installation. The folder needs room for all files.

```sh
php artisan royalties:assemble-backup 2026-11-24-020000-daily --to=/tmp/restore
```

Good to know:

- The settings, with the keys of the backups' own bucket, are stored encrypted in the database. With another `APP_KEY` they count as not set, and the bucket has to be connected again.
- A file counts as changed when its size or its time of last change differs. Stored files are never edited in place, so this is exact.
- A backup needs `mysqldump` or `mariadb-dump` on the server for MySQL and MariaDB; other databases than these and SQLite are not backed up.
- A run that fails leaves no backup behind and is not tried again that night; what it uploaded is removed by the next run that succeeds. The reason is on the settings page and in the log.
- Outside production the folder is `<APP_ENV>/backups`, as for files.

## When an update leaves the site in maintenance mode

The updater from [Installation](02-installation.md#updating) goes back to the previous version when a step fails. If going back fails as well, for example because the server has no disk space left, it leaves the site in maintenance mode instead of opening it half installed. **Settings → Updates** cannot be reached then. On the server:

1. Read the end of `storage/logs/update.log` to see which step failed.
2. Fix the cause.
3. Finish by hand:

```sh
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan optimize
php artisan horizon:terminate
php artisan up
```

The database copy made before the update is in `storage/app/update-backups`.

## After every deployment

- `php artisan migrate --force` has run.
- `php artisan optimize` has run, so configuration changes are in effect.
- Horizon was restarted, so background jobs use the new code.
- The web server's code cache was emptied (`php artisan royalties:reset-code-cache`, or a reload of PHP-FPM) where every deployment gets a folder of its own or the server is set up with `opcache.validate_timestamps=0`.
- The interface was built (`npm run build`).

## Good to know

- Building a delivery package, a Zebralution ZIP, a Subvert ZIP or a Bandcamp ZIP writes to the system's temporary directory first. It needs as much free space as the release is large, and the web server has to allow the request to run for several minutes.
- The API and the MCP server need nothing set up on the server: the keys their tokens are signed with are made on first use and kept encrypted in the database. They are only reached once an admin makes a token under **Settings → API tokens**; see [API and MCP server](53-api-and-mcp.md).
- Server-side rendering is switched off. The application sits behind a login, so it gains nothing from it, and no Node process has to run in production.
- Plan a switch-over for a time when you are at your desk. Nothing in it needs a night shift: importing a database dump of a small label takes seconds.
