# Upgrading

## Laravel 13 / PHP 8.3 (base 2026-10-28)

The base runs on Laravel 13 and needs **PHP 8.3 or newer** (the Docker images ship 8.3). A fresh install needs none of the steps below; they are for an install that already runs an earlier base.

### Before upgrading an existing install

1. PHP 8.3 or newer with the extensions in `INSTALL.md`.
2. Every password in `users.password` and `admin_users.password` must be a bcrypt hash (`$2y$...`). Laravel 11+ refuses other hashes: `SELECT COUNT(*) FROM users WHERE password NOT LIKE '$2y$%'` must be 0 (run it with a statement timeout).
3. Flush the cache and empty the queues in the maintenance window: serialised Carbon 2 objects do not unserialise into Carbon 3. No migration is needed for the framework or for Sanctum 4 (`personal_access_tokens` is unchanged).
4. Build a new vendor/image (`composer install`): the lock is resolved against PHP 8.3.
5. Keep `.env` as it is. `SANCTUM_*`, `CORS_ALLOWED_ORIGINS` and `TRUSTED_PROXIES` keep their names.

### What changed for people who write code

- Carbon 3: `diffInSeconds/Minutes/Hours/Days/...` return a signed float. Pass `true` as the second argument for the old absolute value and cast with `(int)` for the old whole number.
- The week is Sunday to Saturday on every server and in every language: there is no week setting. `App\Support\FixedWeek` makes an argument-less `startOfWeek()` / `endOfWeek()` Sunday-based; code that decides money should still pass `Carbon::SUNDAY` / `Carbon::SATURDAY` explicitly.
- Migrations: `->change()` no longer keeps the column's old modifiers (write every modifier you want to keep), and `getDoctrineSchemaManager()` is gone (use `Schema::getIndexes()` / `Schema::hasIndex()`). `doctrine/dbal` is no longer pulled in by the framework.
- The `image` validation rule refuses SVG unless it is written `image:allow_svg`.
- The CORS middleware is Laravel's own `Illuminate\Http\Middleware\HandleCors`; the `fruitcake/laravel-cors` package is gone, and so is `laravel-admin-ext/helpers` (the in-browser database/artisan terminal and scaffolder).
- Sanctum 4 names its CSRF key `validate_csrf_token` (`config/sanctum.php`).

### Known advisory

`encore/laravel-admin` 1.8.19 (CVE-2023-24249, arbitrary file upload) has no fixed release. It is ignored in `composer.json` with its reason: every upload field of the panel goes through `App\Admin\Fields\NamesUploadsByContent`, which names the stored file after its content and refuses anything that is not media. Do not add an upload field that does not use `Form::file/image/multipleFile/multipleImage`.

### Features

A feature you install must be a release built for this base; the Carbon and migration items above apply to any feature you write yourself.
