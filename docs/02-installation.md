# Installation

How to get Label Office running: what the server needs, the installation itself, and creating the first account. For a production server continue with [Configuration](03-configuration.md) and [Deployment](04-deployment.md) afterwards.

## Server requirements

| Component               | Requirement                                                                                                                                                                                                                                                                               |
| ----------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP                     | 8.4 or newer (8.4 and 8.5 are in daily use)                                                                                                                                                                                                                                               |
| PHP extensions          | `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `intl`, `mbstring`, `openssl`, `pcntl`, `pdo` with the driver of your database, `posix`, `redis`, `session`, `simplexml`, `sockets`, `sodium`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `zip`               |
| Optional PHP extensions | `gd` for cover thumbnails, `exif` to honour the rotation of photos                                                                                                                                                                                                                        |
| Composer                | 2.x                                                                                                                                                                                                                                                                                       |
| Node.js                 | 22 or newer, with npm (only needed to build the interface)                                                                                                                                                                                                                                |
| Database                | MySQL 8, MariaDB 10.11 or newer, or SQLite. Every change is tested on SQLite and on MariaDB. PostgreSQL is supported by the framework but not tested with this application.                                                                                                               |
| Redis                   | For the queue. Optional: see "Without Redis" in [Configuration](03-configuration.md).                                                                                                                                                                                                     |
| ffmpeg                  | Built with `libmp3lame`, for the MP3 playback copies of audio masters. Optional.                                                                                                                                                                                                          |
| poppler-utils           | `pdftotext` and `pdftoppm`, for reading PDF receipts with an AI service and lists of plays in the airplay research. Optional.                                                                                                                                                             |
| Outbound HTTPS          | To `api.frankfurter.dev`, which serves the European Central Bank's reference rates for costs in other currencies, and to the services a label connects (Bandcamp, DataForSEO, an AI service). Without it a cost in another currency without a rate you typed shows **no rate**. Optional. |
| Cron                    | One entry that runs the scheduler every minute.                                                                                                                                                                                                                                           |
| Mail                    | An SMTP account or a mail service. Sign-in codes and invitations are sent by email.                                                                                                                                                                                                       |
| Storage                 | Disk space for release files, or an S3-compatible bucket. Masters are large: plan for roughly 300 MB per release with WAV masters.                                                                                                                                                        |

> **Note:** Check the extensions of the PHP version the command line uses as well as the one the web server uses: `php -m`. A server can have several PHP versions installed, and one of them may be missing `pdo_mysql` or `dom`. Every `php artisan` command in this handbook must be run with a complete one, for example `php8.4 artisan …`.

## Local installation

```sh
git clone https://github.com/wrklst/label-office.git
cd label-office
touch database/database.sqlite   # only when using SQLite, the default
composer setup                   # installs, creates .env, migrates, builds
composer dev                     # serves the app, runs the queue and watches assets
```

`composer setup` does five things: installs the PHP packages, copies `.env.example` to `.env` if there is none, generates the application key, runs the database migrations, and installs and builds the interface.

The application is then at `http://localhost:8000`.

### Using MySQL instead of SQLite

Create an empty database, then set these values in `.env` before running `composer setup` (or run `php artisan migrate` afterwards):

```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=label_office
DB_USERNAME=label_office
DB_PASSWORD=your-password
```

For MariaDB the values are the same with `DB_CONNECTION=mariadb`.

### From a release archive, without Composer and Node.js

Every version is also published under [Releases](https://github.com/wrklst/label-office/releases) on GitHub with an archive, `label-office-{version}.tar.gz`. It holds the application as it is in the repository at that version, with the PHP packages installed and the interface built, so the server needs neither Composer nor Node.js. It is built with PHP 8.4 and runs on 8.4 and newer.

```sh
VERSION=v0.0.10beta   # the version to install, as listed under Releases
curl -LO "https://github.com/wrklst/label-office/releases/download/$VERSION/label-office-$VERSION.tar.gz"
tar -xzf "label-office-$VERSION.tar.gz"
cd "label-office-$VERSION"
cp .env.example .env              # then enter the database and the mail account in it
php artisan key:generate
php artisan migrate --force
```

Continue with [Configuration](03-configuration.md) and [Deployment](04-deployment.md) as for an installation from git. The archive is also what the Docker image below is built from, and what a package for a server system such as YunoHost can be built from.

An installation from an archive is no git clone, so it cannot update itself and **Settings → Updates** says so. To update, unpack the newer archive, move `.env` and the folder `storage` over from the old installation, and run `php artisan migrate --force` and `php artisan optimize` in the new one.

### With Docker

Every version is also published as a Docker image, `ghcr.io/wrklst/label-office`, built from the release archive. It holds the web server (Apache with PHP 8.4), ffmpeg, poppler-utils and the MariaDB client, so the server needs Docker with Compose 2.24 or newer and nothing else from the table above. The image is made for 64-bit Intel and AMD processors (`amd64`). A Mac with Apple silicon runs it emulated, with Docker Desktop as with Colima: slower, but enough to try it out.

`compose.yaml` from the repository starts it together with a MariaDB database:

```sh
mkdir label-office && cd label-office
curl -LO https://raw.githubusercontent.com/wrklst/label-office/main/compose.yaml
docker compose up -d
docker compose exec app php artisan royalties:create-user you@example.com --name="Your Name"
```

The application is then at `http://localhost:8080`. Until a mail account is entered, emails are written to the log instead of being sent: `docker compose logs worker` shows the email with the sign-in code. If another program already uses port 8080, choose another one with `LABEL_OFFICE_PORT`, see below.

| Container   | What it does                                                                    |
| ----------- | ------------------------------------------------------------------------------- |
| `app`       | The web server, on port 8080. At every start it brings the database up to date. |
| `worker`    | The queue. It waits in the database, so there is neither Redis nor Horizon.     |
| `scheduler` | Starts what runs by itself, see [Command line](50-command-line.md).             |
| `db`        | MariaDB 10.11. It is reachable from the other three containers only.            |

Release files, logs and the application key are in the volume `storage`, the database is in the volume `database`. Back up both.

**Settings** go into a file `label-office.env` beside `compose.yaml`, with the same `KEY=value` lines that [Configuration](03-configuration.md) describes for `.env`. Only the database is set in `compose.yaml` itself. After a change, run `docker compose up -d` again.

```ini
APP_URL=https://office.example.com
TRUSTED_PROXIES=*
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=office@example.com
MAIL_PASSWORD=your-password
MAIL_FROM_ADDRESS=office@example.com
```

**Compose's own settings** go into a file `.env` beside `compose.yaml`, which Compose reads by itself. The application does not see them.

| Setting                 | Default       | Purpose                                                                                                                     |
| ----------------------- | ------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `LABEL_OFFICE_PORT`     | `8080`        | The port the application is reached at. `127.0.0.1:8080` lets in only programs on the same server, such as a reverse proxy. |
| `LABEL_OFFICE_VERSION`  | `latest`      | The version to run, as listed under Releases.                                                                               |
| `LABEL_OFFICE_PLATFORM` | `linux/amd64` | `linux/arm64` for an image built on an ARM processor, see the end of this section.                                          |

For example, with port 8080 taken by another program: `LABEL_OFFICE_PORT=8090` in `.env`, and `APP_URL=http://localhost:8090` in `label-office.env`.

- **`APP_URL`** has to be the address people open, as soon as that is not `http://localhost:8080`. A request for any other host is refused with "400 Bad Request", and the `worker` and the `scheduler` wait until the `app` container answers under that name.
- **HTTPS:** the image speaks plain HTTP. On a server others reach, put a reverse proxy that holds the certificate in front (Caddy, Traefik, nginx), set `TRUSTED_PROXIES` as described under "Behind a reverse proxy" in [Configuration](03-configuration.md), and set `LABEL_OFFICE_PORT=127.0.0.1:8080` so that only the proxy reaches it. The proxy has to allow uploads of 1 GB.
- **The application key** is made on the first start and kept in the volume as `storage/app/key`. It encrypts the passwords stored under **Settings → Connections**; keep a copy outside the server. To use a key of your own instead, set `APP_KEY` in `label-office.env`.
- **The log** of the web server and the worker is what `docker compose logs` shows. Everything, including what the scheduler starts, is also in `storage/logs` inside the volume, one file a day, kept for 14 days.

**Updating:** `docker compose pull` and then `docker compose up -d` fetch the newest version and start it; the `app` container runs the migrations. The installation is no git clone, so **Settings → Updates** says that it cannot update itself. To stay on one version, set it as `LABEL_OFFICE_VERSION`, for example `v0.0.10beta`.

To build the image yourself, for example on a server with an ARM processor, unpack the release archive of v0.0.10beta or a newer version, which holds the `Dockerfile`, and run `docker build --build-arg VERSION=$VERSION -t ghcr.io/wrklst/label-office:latest .` in its folder. On an ARM processor also set `LABEL_OFFICE_PLATFORM=linux/arm64`. `docker compose up -d` then starts the image you built.

## Create the first account

Nobody can register on their own. Accounts are created on the command line:

```sh
php artisan royalties:create-user you@example.com --name="Your Name"
```

The command prints the address to sign in at. Enter your email there and you receive a one-time code by email. The first account made this way becomes the installation admin, who alone looks after file storage, updates and an AI address on the local network; see [Team, roles and sign-in](40-team-roles-and-sign-in.md). To hand that role to someone else, run `php artisan royalties:hand-over-installation them@example.com`.

> **Note:** Locally, `MAIL_MAILER=log` writes emails to `storage/logs/laravel.log` instead of sending them. Read the code from that file, or set up real mail first.

After the first sign-in the page **Set up your label** asks for the label's name and its accounting currency. From then on further people are invited in the interface under **Settings → Team**; see [Team, roles and sign-in](40-team-roles-and-sign-in.md).

### Demo data

```sh
php artisan db:seed
```

creates the user `test@example.com` with the password `password` and a label called "Demo Label". Do not run this on a server that is reachable from the internet, or delete the account right after.

## Checking the installation

| Check               | How                                                                                                            |
| ------------------- | -------------------------------------------------------------------------------------------------------------- |
| The interface loads | Open the address in a browser. A "Vite manifest" error means the interface was not built: run `npm run build`. |
| The queue runs      | `php artisan horizon:status` says "Horizon is running".                                                        |
| The scheduler runs  | `php artisan schedule:list` shows the jobs and when they are next due.                                         |
| Mail works          | Request a sign-in code and see that it arrives.                                                                |
| ffmpeg is found     | `ffmpeg -version` prints a version as the user PHP runs as.                                                    |
| Files can be stored | Upload a cover to a release.                                                                                   |

## Updating

The application can update itself to each new tagged version of the repository it was cloned from.

- **On demand:** open **Settings → Updates** and click **Update to …**, or run `php artisan royalties:update` on the server. **Check again** on the page asks the repository for new tags; `php artisan royalties:update --check` only says whether a newer version exists.
- **Automatically:** under **Settings → Updates**, tick **Install new versions automatically** and choose the hour in **At** (13:00 unless you change it). The check runs once a day at that hour, in server time, and installs the newest version if there is one. A version that failed is not tried again by itself.

The page **Updates** is shown to the installation admin only. An update asked for there is carried out by the scheduler within a minute, so the scheduler from [Deployment](04-deployment.md) has to run. The page shows the version that runs, **Up to date** or **{version} is available**, and the result of the last update.

The page says **Cannot update itself**, with the reason, and hides the update buttons and the automatic setting, when the installation is not a git clone of the repository (for example a release archive), when it is put in place by a deployment tool, or for one of the other reasons in the list below. Then update by deploying or by hand.

### How often a version appears

A scheduled job on GitHub (`.github/workflows/version.yml`, 02:17 UTC) gives `main` the next version tag once a day, when `main` has changed since the last tag and its tests passed. A day without changes or with failing tests brings no version. The same job publishes each version under Releases on GitHub with its archive. An installation with automatic updates can therefore receive at most one new version a day, and none on a day nothing was released; it always installs the newest tag, so several missed days become one update. A tag that has been published is never moved or deleted on GitHub, so a version number always means the same code.

What an update does, in this order:

1. It checks that it can run at all. It refuses when the installation is not a git clone, when files of the application were changed on the server, when the installation has commits the new version does not contain, when `composer`, `npm` or `bash` is missing, and when the installation is put in place by a deployment tool such as Forge or Envoyer.
2. It copies the database to `storage/app/update-backups`. The three newest copies are kept. Without a copy there is no update.
3. It puts the site in maintenance mode, removes the cached configuration and routes, moves the code to the new version, installs the packages, builds the interface, runs the migrations, has the web server empty its PHP code cache (OPcache) and restarts the background worker.
4. If any of that fails, it puts the previous version back and opens the site again. A version that failed is not tried again automatically; you can try it again on demand.

What happened is shown under **Settings → Updates**; the details are in `storage/logs/update.log`.

> **Note:** Versions are tags such as `v1.2.0`, also `v0.0.2beta` or `v1.3.0-rc.1`. Other tags are ignored. The newest by version number counts, and a beta counts as older than the version it leads to.

> **Note:** The updater installs whatever the repository it was cloned from has tagged. It does not check signatures. Clone from a repository you trust.

> **Note:** OPcache belongs to the web server's PHP, which a command cannot reach. The updater therefore calls the site itself, at the address in `APP_URL` and with a signed link, while it is still in maintenance mode. This matters on servers set up with `opcache.validate_timestamps=0`, which otherwise go on running the old code. If the server cannot reach its own address, the update still finishes and `storage/logs/update.log` says that the cache was not emptied; reload PHP-FPM then. A server that uses OPcache preloading has to reload PHP-FPM after every update in any case. Where several sites share one PHP-FPM, they share its OPcache too: emptying it makes all of them compile their code again, which slows their next requests for a moment and does nothing else.

The database copy is made with `mysqldump` (or `mariadb-dump`) for MySQL and MariaDB, and by copying the file for SQLite. With another database, back it up yourself and run `php artisan royalties:update --without-backup`.

### Updating by hand

```sh
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan horizon:terminate    # the process manager starts it again with the new code
```

Migrations only ever add to the database; an update does not delete data. Make a database backup before every update regardless.

## Good to know

- The application key in `.env` (`APP_KEY`) encrypts stored secrets such as the Bandcamp credentials, the DataForSEO password and AI service keys. If you lose it or change it, those have to be entered again. Keep it with your backups.
- `.env` is for the basic connections of the server only: database, Redis, mail, file storage. Everything a label can change is in the interface under **Settings**.
- Running tests never touches your data: they use an in-memory database and fake file storage.
