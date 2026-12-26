# Upgrading

- A newer base: [INSTALL.md, "Updating an installed server"](INSTALL.md#updating-an-installed-server).
- A newer version of one feature: the next section.
- From a base older than 2026-10-28: the section after it.

## Update one feature

A ZIP of the market holds the WHOLE feature: `server/` is its module folder and `app/` is its part of the Flutter project. So an update replaces the
folders; it is never unzipped over them. A file that the new version dropped would stay behind, the folder would no longer be what we signed, and
the server refuses it: `the module content does not match the signed hash`.

If you changed the feature yourself, your changes are in the folder you put aside: carry them over after the update.

### The server

Run this from the folder that CONTAINS `appgo/`, with the ZIP beside it. Only the first two lines change from one feature to another.

1. **Put the old folder aside and the new one in its place.**

   ```bash
   SLUG=pk_room                        # the slug: the `"slug"` line of server/feature.json in the ZIP
   ZIP=pk-room-1.2.70.zip
   STAMP=$(date +%F-%H%M); mkdir -p new old
   rm -rf "new/$SLUG" && mkdir -p "new/$SLUG" && unzip -q "$ZIP" -d "new/$SLUG"
   DIR=$(dirname "$(grep -l "\"slug\": *\"$SLUG\"" appgo/Modules/*/feature.json)"); echo "$DIR"     # one folder, for example appgo/Modules/RoomPk
   grep '"version"' "$DIR/feature.json" "new/$SLUG/server/feature.json"                               # the version you leave, the version you take

   if [ -f "$DIR/feature.json" ] && [ -f "new/$SLUG/server/feature.json" ]; then mv "$DIR" "old/$SLUG-$STAMP" && cp -R "new/$SLUG/server" "$DIR"
   else echo "stop: the feature is not on this server, or the ZIP is not its ZIP. Nothing was changed"; fi
   ```

   `old/` is next to `appgo/`, not inside it: a second copy under `Modules/` would be read as another feature.

2. **Build, stop, back up the database, and update.** The code is inside the image, so `appgo-app` and `appgo-jobs` are built together. The backup is taken after
   `stop`, so nothing a user did or paid is missing from it. Run the lines one at a time and read each answer:

   ```bash
   cd appgo
   docker compose build appgo-app appgo-jobs
   docker compose stop appgo-app appgo-jobs
   docker compose exec -T mysql sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines "$MYSQL_DATABASE"' | gzip > "../backup-$(date +%F-%H%M).sql.gz"
   ls -l ../backup-*.sql.gz            # not empty
   docker compose run --rm appgo-app php artisan feature:validate "$SLUG"
   docker compose run --rm appgo-app php artisan feature:upgrade "$SLUG" --apply
   docker compose up -d --no-deps appgo-app appgo-jobs
   ```

   If `feature:validate` does not answer `OK`, stop there: nothing in the database has changed. Put the old folder back and start the server as it was, then download
   the ZIP again:

   ```bash
   (cd .. && mv "$DIR" "new/$SLUG-refused-$STAMP" && cp -R "old/$SLUG-$STAMP" "$DIR")
   docker compose build appgo-app appgo-jobs && docker compose up -d --no-deps appgo-app appgo-jobs
   ```

   `feature:upgrade` runs the new migrations of the feature and adds its new panel rows and texts. It changes nothing an admin edited, and it names what to
   update first when the new version asks for a newer feature or a newer base. If the build stops with `The composer package ... is not in composer.lock`,
   the new version uses a package you do not have yet: run the `appgo-composer` lines of step 2 of "Updating an installed server" in
   [INSTALL.md](INSTALL.md#updating-an-installed-server), then build again.

   **`Skipped: <feature> needs <other>, which is not on this server`** (from `migrate`, `appgo:sync` or `feature:upgrade --all`): the feature does not run until
   you add the one it needs. The update left it as it was and went on with the others. Put the missing feature in `Modules/`, build the image again, and run the
   three commands in this order, before the next `migrate`:

   ```bash
   docker compose run --rm appgo-app php artisan feature:install <other> --apply --backup-done   # after a database backup; feature:open opens it
   docker compose run --rm appgo-app php artisan feature:upgrade <feature> --apply               # its migrations and panel rows
   docker compose run --rm appgo-app php artisan appgo:sync                                      # its seeders and default settings
   ```

   If you do not want the skipped feature, set its folder to `false` in the switch file. The message prints its path: with the example compose it is
   `/app/storage/app/modules_statuses.json` inside the container, on the storage volume (`MODULES_STATUSES_FILE`).

3. **Restart the workers and check.**

   ```bash
   docker compose restart appgo-jobs                                   # the queue workers of the feature start with the new code
   docker compose logs --since 3m appgo-jobs | grep "entered RUNNING"  # after a minute: one line for each worker
   docker compose ps                                                   # appgo-app and appgo-jobs: Up
   docker compose exec appgo-app php artisan feature:validate "$SLUG"  # OK
   docker compose exec appgo-app php artisan migrate:status | grep -c Pending     # 0
   ```

The build takes a few minutes while the server still answers; the server is away only from `stop` to `up -d`, a minute or two.

**To go back:** put the old folder in its place and build again. The server remembers the newer version, so it takes an older one only with `--allow-downgrade`. A
migration is never undone: if `feature:upgrade` named a migration, restore the database backup too, while both services are stopped
([INSTALL.md](INSTALL.md#updating-an-installed-server), step 6, shows the commands).

```bash
cd .. && mv "$DIR" "new/$SLUG-undone-$STAMP" && cp -R "old/$SLUG-$STAMP" "$DIR" && cd appgo
docker compose build appgo-app appgo-jobs
docker compose stop appgo-app appgo-jobs
docker compose run --rm appgo-app php artisan feature:upgrade "$SLUG" --apply --allow-downgrade
docker compose up -d --no-deps appgo-app appgo-jobs && docker compose restart appgo-jobs
```

### The app

The app part must be the one of the same ZIP. Run this from the folder of the Flutter project, after a commit, so `git diff` shows what the update changed:

```bash
NEW=/path/to/new/pk_room/app
OLD=/path/to/old/pk_room-app
(cd "$NEW" && find . -name feature.yaml -o -name component.yaml) | while read -r f; do d=$(dirname "$f"); [ ! -d "$d" ] || { mkdir -p "$OLD/$(dirname "$d")"; mv "$d" "$OLD/$d"; }; done
cp -R "$NEW/." .
bash tools/apply-features.sh && python3 tools/apply_features.py --check && flutter analyze lib
```

`flutter analyze` prints many `info` lines: they are fine. A line that starts with `error` is not. Then build the APK. A folder of `lib/src/components/` is shared: several features bring a copy of it. If an `error` is in ANOTHER feature after the
update, put that one component back from `$OLD` and run the last line again. To go back, `git checkout` the commit from before the update.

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

### Known advisories

`encore/laravel-admin` 1.8.19 (CVE-2023-24249, arbitrary file upload) has no fixed release. It is ignored in `composer.json` with its reason: every upload field of the panel goes through `App\Admin\Fields\NamesUploadsByContent`, which names the stored file after its content and refuses anything that is not media. Do not add an upload field that does not use `Form::file/image/multipleFile/multipleImage`.

`predis/predis` 2.x (two advisories) has no fixed release in 2.x. Both are ignored in `composer.json` with their reason. The default client is `phpredis` (`REDIS_CLIENT=phpredis`, the Docker image). A server that sets `REDIS_CLIENT=predis` (a PHP without the `redis` extension, see `INSTALL.md`) is not reached either: the two advisories are in cluster/replication connections and in MONITOR, and the base uses neither. Do not add a Redis cluster or replication connection while the client is `predis`.

### Features

A feature you install must be a release built for this base; the Carbon and migration items above apply to any feature you write yourself.
