# App Go - Backend

The base of a white-label app backend: Laravel 13 on Octane
(Swoole), MySQL 8, Redis, hosted Pusher Channels for realtime, and an
`encore/laravel-admin` panel. On its own it is a complete, small product:
accounts and sign-in, languages, settings, roles and permissions,
notifications, support tickets, bans, and the admin panel with its dashboard.

Everything else is an optional feature that you install into the base. A feature
is a self-contained module under `Modules/<Name>/` that adds its own routes,
tables, panel pages and translations through the base's open slots, and removes
cleanly. The base never names a feature. `php artisan feature:install <slug>`
installs one, `feature:remove` takes it out, `feature:validate` checks it; see
[docs/MODULES.md](docs/MODULES.md).

The companion Flutter mobile app lives in the sibling `app/` folder of the same ZIP. This
backend serves that app (`/api/*`) and the browser-based admin panel (`/admin`)
from one codebase and one database.

## Two documents you need before touching anything

- **[docs/INSTALL.md](docs/INSTALL.md)** — take a fresh server to a live,
  HTTPS platform with Docker Compose. This is the path a buyer runs.
- **[INSTALL.md](INSTALL.md)** — a local dev setup (PHP + MySQL,
  `artisan serve`, no Docker, no Octane) for reading and changing the code.

Read whichever matches what you're doing before running any command.

Building a client against the API? Start at [docs/API.md](docs/API.md#before-your-first-request).

## Everything else

| Document | What it's for |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | How the base is built: what it leaves empty for features, how a feature is installed and removed, Octane constraints, the admin panel, realtime auth, white-label order, language, queues, deploy model |
| [docs/API.md](docs/API.md) | The API endpoints of the base: which need a token, what they accept, and the controller behind each one. Generated from the routes by `tools/api-reference.php` - regenerate it after changing routes or validation. An installed feature adds its own endpoints |
| [docs/CONFIGURATION.md](docs/CONFIGURATION.md) | The `.env` keys the base reads, what each does, and whether the admin panel can override it |
| [docs/BRANDING.md](docs/BRANDING.md) | Renaming the app, changing the logo/colors, and building a branded APK |
| [docs/REALTIME.md](docs/REALTIME.md) | For a feature developer: when to use Firebase (a notification to a person) and when Pusher (live events on an open screen), with complete code for `Notifier`, `Ticker`, `UserStatus`, a private channel and `RealtimeGate`, and what happens with no Pusher keys |
| [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) | Real symptoms and their actual root cause |
| [docs/FEATURE-TESTS-AND-CI.md](docs/FEATURE-TESTS-AND-CI.md) | For a feature developer: what a feature test may import, the shared test tools, how to read a CI result (`FILES RUN x/y`, `FILES NOT RUN`, the `needs` budget), and the rule that a feature never deletes another feature's rows |

## Before you run the test suite, read this

`php artisan test` runs `RefreshDatabase` on several tests, which is
`migrate:fresh` — **it drops every table**. The file that points tests at a
safe, throwaway database (`.env.testing`) is deliberately not shipped in your
copy of the repo (it's per-server, like `.env`). If you create `.env.testing`
carelessly — or skip creating it and the suite falls back to your real `.env`
— **one test run can destroy your live platform with no prompt**.

Never run `php artisan test` on a server with real users until you have read
[docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md#the-test-suite-can-destroy-your-database)
and created a dedicated test database from `.env.testing.example`.

## Requirements at a glance

- Docker + Docker Compose (production path) — see `docs/INSTALL.md`. You put the `server/` folder of the ZIP on the server (no git needed; `app/` is the mobile app's code and stays on your computer), the first image build takes about 5 minutes, and a server that already runs nginx, or a second install on one host,
  skips Caddy: see "Server with its own nginx" in the same document
- After the first login, upload the Firebase service account (Settings → Third Party Settings → Notification Settings tab) and enter the Pusher keys (Settings →
  Realtime); until then push notifications and realtime events do nothing
- PHP 8.3 or newer, Composer 2.x, MySQL 8.0/MariaDB 10.4+ (local dev path) — see `INSTALL.md`. A feature copied into `Modules/` that needs composer packages: run `php tools/feature-packages.php --update` before `composer install`
- A domain name you control, pointed at your server, before you go live.
  **HTTPS on a bare IP address is not possible** — see `docs/TROUBLESHOOTING.md`.
