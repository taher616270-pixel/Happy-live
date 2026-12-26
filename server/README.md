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
installs one, `feature:remove` takes it out, `feature:validate` checks it.

The Flutter app is the `app/` folder of the same download. This
backend serves that app (`/api/*`) and the browser-based admin panel (`/admin`)
from one codebase and one database.

## Where to start

| I want to | Read |
|---|---|
| Put the site on a server, with HTTPS | [docs/INSTALL.md](docs/INSTALL.md) |
| Run the code on my own computer, to read it and change it | [INSTALL.md](INSTALL.md) |
| Change the name, the logo and the colors, and build the app | [docs/BRANDING.md](docs/BRANDING.md) |
| **Build a feature of my own** | [docs/MODULES.md](docs/MODULES.md) |
| Update a feature, or the base | [docs/UPGRADING.md](docs/UPGRADING.md) |
| Find out why something does not work | [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) |
| Call the API from an app | [docs/API.md](docs/API.md#before-your-first-request) |

## All the documents

| For the server | |
|---|---|
| [docs/CONFIGURATION.md](docs/CONFIGURATION.md) | The `.env` keys, what each does, and whether the panel can replace it |
| [docs/login-social-keys.md](docs/login-social-keys.md) | Where the keys of Facebook, TikTok, X and Snapchat sign-in go |

| To build a feature | |
|---|---|
| [docs/MODULES.md](docs/MODULES.md) | The full reference: the folder, `feature.json`, every place of the base a feature can fill, language, tests, versions and signing |
| [docs/FEATURE-CONTRACT.md](docs/FEATURE-CONTRACT.md) | What is required from a feature and what is optional. `php artisan feature:contract <slug>` checks it |
| [docs/FEATURE-TESTS.md](docs/FEATURE-TESTS.md) | The tests of a feature: what they may use, and how to run them |
| [docs/PANEL-UI-KIT.md](docs/PANEL-UI-KIT.md) | Every component of the panel, with examples |
| [docs/REALTIME.md](docs/REALTIME.md) | Notifications to a person, and live events on an open screen |
| [docs/GLOSSARY.md](docs/GLOSSARY.md) | The words to use in a text, in English and Arabic |
| [docs/REQUIRES-VERSIONS.md](docs/REQUIRES-VERSIONS.md) | Asking for a version of another feature |
| [docs/design/user-payload.md](docs/design/user-payload.md) | Adding a value of yours to the user the API answers |
| [docs/effect-outbox.md](docs/effect-outbox.md) | Work that must be done after the answer, and never twice |

| How the base is made | |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | The decisions behind the code |
| [tests/README.md](tests/README.md), [tests/Feature/Regression/README.md](tests/Feature/Regression/README.md) | Running the tests of the base |
| [app/Console/Commands/Audit/README.md](app/Console/Commands/Audit/README.md) | Proving that a change in the code did not change the panel |
| [tools/panel-assets/README.md](tools/panel-assets/README.md) | Building the styles and the scripts of the panel |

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
- After the first login, upload the Firebase service account (Settings → Third Party Settings → Notification Settings tab) and enter the Pusher keys (Settings → Third Party Settings → Pusher tab); until then push notifications and realtime events do nothing
- PHP 8.3 or newer, Composer 2.x, MySQL 8.0/MariaDB 10.4+ (local dev path) — see `INSTALL.md`. A feature copied into `Modules/` that needs composer packages: run `php tools/feature-packages.php --update` before `composer install`
- A domain name you control, pointed at your server, before you go live.
  **HTTPS on a bare IP address is not possible** — see `docs/TROUBLESHOOTING.md`.

## License

The base is free and open source, under the [MIT License](LICENSE). The paid features of the market are not part of it: each one has its own terms.
