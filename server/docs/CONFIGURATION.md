# Configuration reference

Every key a deployer sets, and — for the ones that matter —
whether the admin panel can override it. The keys the base reads are all here: the ones in `.env.example` first, then
[the keys that are not in `.env.example`](#other-keys-the-base-reads). A key that is in neither is a stock Laravel key (the mail
transports of other providers, the SQS and DynamoDB drivers) read from `config/*.php` as the framework documents it.

## The resolution order

Most per-deployment values (identity, feature credentials, Firebase,
media URLs) resolve in this order, checked at the moment they're used:

```
DB setting (admin panel)  →  .env  →  empty
```

The panel wins. This is what lets you rebrand or reconfigure a running
deployment from the UI, with no code change and no redeploy — the `.env`
entry only matters as the fallback for a setting nobody has filled in on the
panel yet.

Two groups are the deliberate exception:

- **Raw secrets — `.env`-only, never moved into the database:** `APP_KEY`,
  `DB_PASSWORD`, and any feature
  secret you configure directly as an env var instead of from the panel.
- **Live-connection-breaking values — `.env`-only, no panel field exists at
  all:** `SESSION_DOMAIN`, `CORS_ALLOWED_ORIGINS`.
  Changing these while clients are connected would disconnect every live
  session, so they're treated as install-time decisions, not runtime
  settings.

Firebase is a common point of confusion because it looks like an env-only
integration but isn't: see [Firebase](#firebase) below.

## Core application

| Key | Required | Notes |
|---|---|---|
| `APP_KEY` | **Yes** | Empty = every request 500s. No fallback exists. |
| `APP_ENV` | Yes | `production` for any real deploy. Guards destructive artisan commands (`migrate`, `db:seed` need `--force` under `production`). |
| `APP_DEBUG` | Yes | `false` in production — a stack trace in a response is an information leak. |
| `APP_URL` | Yes | Same host as `APP_DOMAIN`. Used for the `public` storage disk URL and framework-generated links. |
| `DB_HOST` | Yes | The Docker service name (`mysql`), not `localhost`, inside the compose stack. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Yes | Must match whatever you set for the `mysql` service. |
| `QUEUE_CONNECTION` | Yes | Keep `redis` in any deploy with more than one worker. |
| `FILESYSTEM_DRIVER` | Yes | `local` unless you deliberately move media to S3 (see [Storage](#storage)). |
| `REDIS_CLIENT` | Yes | `phpredis` (baked into the Docker image). Use `predis` only if you're running the app outside Docker without the `redis` PHP extension. |

## Gateway (Caddy)

| Key | Notes |
|---|---|
| `APP_DOMAIN` | Your single public domain. Consumed by `docker-compose.yml` and the `Caddyfile`, **not** by Laravel directly. Must resolve in DNS to this server before you rely on HTTPS — see `INSTALL.md`. |
| `ACME_EMAIL` | Let's Encrypt notice address. An empty value is a Caddy config parse error — the proxy won't start at all. |

## Email

`.env.example` ships `MAIL_MAILER=log`: every mail the platform sends (the sign-up code, the password reset, a customer-service
message) is written to the log and goes nowhere. Registration by email and "forgot password" do not work until a mail server is set.
Two ways, the panel wins:

- **The panel**: Settings → Third Party Settings → the **Email Settings** tab (host, port, encryption, user, password, from address). Send
  the test mail from the same tab.
- **The console**: `php artisan account-mail:configure` writes the same rows.
- **`.env`** (used while the panel rows are blank): `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION` (`tls`), `MAIL_USERNAME`,
  `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` (defaults to the app's name). `MAILGUN_*` and `POSTMARK_TOKEN` are for those
  transports.

## Debug tooling

| Key | Notes |
|---|---|
| `TELESCOPE_ENABLED` | Keep `false` on any real deploy. Telescope's watchers write every request/query/job into `telescope_entries`, which grows unbounded and adds write overhead to every request. |

## Cache / Redis

| Key | Notes |
|---|---|
| `CACHE_DRIVER` | `redis` in any multi-worker deploy. `Cache::lock()` and the scheduler's overlap guards only coordinate correctly across Octane workers and the separate jobs container when they share one store. `file` is a documented fallback only for a genuinely single-host, no-Redis install — multi-worker guards will not hold on it. |
| `CACHE_DRIVER` (OTP guess limit) | The limit of 5 wrong guesses per address on a recovery code is exact on `redis` only. On `file` the count can pass the limit under parallel requests; the hard limit is the code's own 30 wrong guesses (one conditional UPDATE), which holds on any store. |
| `REDIS_HOST` | Ships `127.0.0.1`, which inside a container means the container itself. The compose stack overrides this to `redis` at the service level — don't remove that override if you write your own compose file. |

## Realtime (Pusher)

The keys are the panel's Settings → General Settings → Realtime tab; `.env` is only the fallback while a row is blank.

| Key | Notes |
|---|---|
| `BROADCAST_DRIVER` | Keep `pusher`. |
| `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_CLUSTER` | From your Pusher Channels app (App Keys). The app receives the key and the cluster (`/config/settings`), never the secret. |
| `PUSHER_HTTP_TIMEOUT` | Synchronous publish timeout in seconds. |

## White-label identity, media

Everything in this section of `.env.example` follows the DB→env→empty
resolution order described above, except where noted.

| Key | What it's for | Panel override |
|---|---|---|
| `APP_ORIGIN_NAME` | App identity string | Yes |
| A feature's credentials | Each feature documents its own keys | Yes, when the feature offers a panel setting; it overrides the env var at runtime. Leave the key blank to disable what you don't use. |
| `SENDER_ID`, `FIREBASE_PROJECT_NAME`, `FIREBASE_DATABASE_URI`, `APP_LOGO` | Legacy/fallback Firebase and logo env vars | See [Firebase](#firebase) — in practice these are dead unless you deliberately skip the panel |
| `CORS_ALLOWED_ORIGINS`, `SESSION_DOMAIN` | Browser CORS origins / cookie domain | **Env-only**, no panel field. Blank `SESSION_DOMAIN` = host-only cookie. |

### Storage

`FILESYSTEM_DRIVER=local` keeps uploads on the server's own disk
(`storage/app/public`, served at `APP_URL/storage`). To move to S3-compatible
storage instead: set `FILESYSTEM_DRIVER=s3`, fill `AWS_ACCESS_KEY_ID`,
`AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_URL`, and
install the adapter package
(`composer require league/flysystem-aws-s3-v3 "^3.0"`) — it is not bundled by
default.

One thing to know about the `local` driver: only `storage/app/public` is
published. A file written to `storage/app/<dir>` instead of
`storage/app/public/<dir>` exists on disk but returns 404 over HTTP, because
the public symlink points one level deeper. If an uploaded image is missing
from the site but present on the server, check which of those two paths it
actually landed in.

### Firebase

Firebase is **not** a plain env-var integration, despite `config/firebase.php`
referencing `FIREBASE_API_KEY`, `FIREBASE_PROJECT_ID`, etc. Those envs are
dead fallbacks for the case where nothing has been set anywhere else. In
practice, every Firebase value — client-side and server-side — is a row in
the `settings` table, edited from two different panel screens:

- **Settings → Third Party Settings** — the client-side config the mobile app
  needs for Firebase Auth (sign-in methods): per-platform API keys,
  app IDs, sender ID, auth domain, etc. A sign-in add-on adds its own cards here.
- **Settings → Third Party Settings → Notification Settings tab** — `firebase_project_name` and
  `firebase_service_account_json`: paste the full service-account JSON
  content directly into the text field. This one JSON is the server-side
  credential used both for sending FCM pushes **and** for verifying sign-in
  tokens (`Common::firebaseCredentials()` is the single
  resolver both consumers call). There is no file to place on disk and no
  env var to point at one — pasting it into the panel field is the entire
  setup.

Note on the free Firebase tier: new projects are capped at a small number of
SMS per day. That is enough to test a verification flow and nowhere near
enough for a live launch — plan the upgrade before you start acquiring users,
not after registrations start failing.

### `APP_PANEL_LANG`

The admin panel's **starting** language, before anyone has chosen one
(`config/admin.php` → `env('APP_PANEL_LANG', 'ar')`). Ships as `APP_PANEL_LANG=ar`; set it to
`en` or any code present in the `languages` table.

This is only the default. Once the panel is up, each person switches language
from the button in the navbar — that stores a `locale` cookie and takes effect
immediately, with no `.env` edit and no redeploy. You only come back to this
key to change what a brand-new visitor sees first.

**Two things that will silently break this:**

1. `docker compose restart` does not re-read `.env` — you need
   `docker compose up -d --force-recreate appgo-app`.
2. The line must end with `LF`, not `CRLF`. Editing `.env` on Windows with an
   editor that saves `CRLF` turns `APP_PANEL_LANG=ar` into the value `ar\r`, which
   fails the locale match silently — the panel stays in English with no
   error anywhere.

## Other keys the base reads

None of these is in `.env.example`; each has a default that fits a normal Docker install, so you set one only for the reason in the table.

| Key | Default | What it does |
|---|---|---|
| `ADMIN_ALLOWED_IPS` | empty | Comma-separated IPs allowed to open `/admin`; empty = anyone who can sign in |
| `ADMIN_ROUTE_PREFIX` | `admin` | The panel's URL prefix |
| `ADMIN_HTTPS` | on when `APP_URL` is `https://` | Forces panel links and assets to `https` |
| `APP_FORCE_HTTPS` | on when `APP_URL` is `https://` | Forces generated links to `https` |
| `ADMIN_SKIN` | `skin-black-light` | Leave it as it is. An old name from laravel-admin: the stylesheets of its other skins are not loaded, so another value gives no new colours. The panel's colours are in Settings > App colors |
| `ADMIN_PJAX_SERVER` | `true` | Partial page loads in the panel |
| `API_PREFIX` | empty | A prefix in front of `/api` routes |
| `APP_NAME_EN`, `APP_NAME_AR` | `App Go` | The app's name in English and Arabic until the Brand Settings tab holds one |
| `COMPANY_NAME` | `APP_NAME` | The company name the panel layout uses |
| `ASSET_URL` | empty | A CDN base for asset links |
| `APPGO_MARKET_URL` | the company site | Where the App Features screen sends you to get features |
| `APPGO_SYNC_AFTER_MIGRATE` | `true` | `php artisan migrate` ends with `appgo:sync`; `false` skips it (run `appgo:sync` yourself after every migrate) |
| `FEATURES_CHANNEL` | `release` | `release` trusts only released signatures (`signature.json`); `dev` (the team test server only) also trusts `signature.dev.json`. Any other value is `release` |
| `FEATURES_DISABLED` | empty | Comma-separated feature slugs the registry ignores (a switch for tests and recovery) |
| `MODULES_STATUSES_FILE` | `modules_statuses.json` | The file holding which features are on |
| `FIREBASE_APP_ID`, `FIREBASE_AUTH_DOMAIN`, `FIREBASE_MESSAGING_SENDER_ID`, `FIREBASE_STORAGE_BUCKET`, `FIREBASE_VAPID_KEY` | empty | Fallbacks for the client-side Firebase keys; the panel (Third Party Settings) wins |
| `FILE_NAME` | empty | A service-account file path used only when the panel's JSON field is empty |
| `FRONTEND_URL` | empty | An extra host Sanctum treats as stateful |
| `MEDIA_BASE_URL` | the disk's URL | An absolute base for media URLs |
| `HTTP_GZIP` | `false` | Compress responses in the app; keep off when nginx already does |
| `PANEL_FRAGMENT_CACHE` | `true` | Caches the sidebar per administrator; `false` turns it off |
| `SERVER_TIMING` | `false` | Adds a `Server-Timing` header (measuring only) |
| `IDEMPOTENCY_ENFORCE_KEY` | `false` | `true` rejects (428) a request without an `Idempotency-Key` header on the endpoints guarded by it; keep `false` while published app builds do not send the header |
| `IDEMPOTENCY_HEADERLESS_WINDOW_SECONDS` | `10` | A header-less repeat of the same request within this many seconds is refused (409); `0` turns the guard off |
| `QUEUE_NAME`, `REALTIME_QUEUE`, `REALTIME_BLOCK_FOR` | `default`, `realtime`, `5` | The queue names and the blocking read of the realtime queue |
| `QUEUE_FAILED_DRIVER` | `database-uuids` | Where failed jobs are stored |
| `REDIS_PASSWORD`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_SESSION_DB`, `REDIS_PREFIX`, `REDIS_URL`, `REDIS_QUEUE_READ_TIMEOUT` | none, `0`, `1`, `2` | The Redis password, the three database numbers, a key prefix and the queue read timeout |
| `CACHE_PREFIX` | from `APP_NAME` | Prefix of every cache key; set it when two installs share one Redis |
| `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_COOKIE`, `SESSION_SECURE_COOKIE`, `SESSION_STORE`, `SESSION_CONNECTION` | `file`, `60`, from `APP_NAME`, `true` | Session storage and cookie. Never set `SESSION_SECURE_COOKIE=false` on a real deploy |
| `OCTANE_SERVER`, `OCTANE_PORT`, `OCTANE_WORKERS`, `OCTANE_TASK_WORKERS`, `OCTANE_MAX_REQUESTS`, `OCTANE_GARBAGE_COLLECTION`, `OCTANE_CACHE_TABLE_SIZE`, `OCTANE_TICK_FREQUENCY` | `swoole`, `8000`, auto, auto, `500`, `50`, `32000`, `1000` | The Octane server; the worker count follows the CPU count when empty |
| `SWOOLE_LOG_LEVEL`, `SWOOLE_PACKAGE_MAX_LENGTH` | `5`, 300 MB | Swoole's log level and the largest request it accepts |
| `LOG_DAILY_DAYS` | `7` | Days of daily log files kept |
| `LOG_SLACK_WEBHOOK_URL`, `LOG_STDERR_FORMATTER`, `LOG_DEPRECATIONS_CHANNEL`, `PAPERTRAIL_URL`, `PAPERTRAIL_PORT` | empty | The optional log channels |
| `BCRYPT_ROUNDS` | `10` | Password hashing cost |
| `DB_CONNECTION_TIMEOUT`, `DB_FOREIGN_KEYS`, `DB_SOCKET`, `DATABASE_URL`, `MYSQL_ATTR_SSL_CA` | `10`, `true`, empty | Connection options; `DB_MAX_EXECUTION_TIME_MS` and `DB_LOCK_WAIT_TIMEOUT` are in `.env.example` |
| `SANCTUM_STATEFUL_DOMAINS` | `APP_URL` host plus localhost | The hosts whose requests carry a session |
| `TELESCOPE_*` | watchers on | Only read while `TELESCOPE_ENABLED=true`, which stays `false` on a real deploy |
| `CACHE_ENABLE`, `CACHE_FILE_PATH`, `APP_SETTINGS_PATH`, `VIEW_COMPILED_PATH`, `MEMCACHED_*` | | Internal paths and switches (tests and unusual hosts) |

## Octane-specific rule (applies to any of the above)

After changing anything the app reads once at boot or caches for the life of
a worker — a `.env` value after a `--force-recreate`, or (rarely) a setting
that isn't already covered by the panel's own cache-invalidation on save —
`cache:clear` is not enough on this stack. Octane's workers stay alive across
requests and hold that state in memory from when they started:

```bash
docker compose exec appgo-app php artisan octane:reload
```
