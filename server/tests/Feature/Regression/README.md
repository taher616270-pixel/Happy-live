# Regression suite

Access-control and panel-isolation guards (RBAC on every admin route, preview-session isolation, fresh-install admin access, service-token device sessions).
These run against a **real MySQL** schema (`appgo_qa_test`), not sqlite, because they prove row-locking,
column-type and unique-index behaviour that sqlite cannot reproduce (see `RegressionTestCase`).

## Running

```sh
# from backend/ — migrate the test DB first, then run the suite
php artisan migrate --force
phpunit -c phpunit.regression.xml
```

## Required setup step: migrate before phpunit

The `appgo_qa_test` schema is sometimes provisioned from a dump and drifts behind
the migrations (missing tables/columns). When that happens `RegressionTestCase`
**skips** the affected guards instead of failing — a false green.

Always bring the test DB to the current schema first:

```sh
php artisan migrate --force
php artisan db:seed --class=AdminMenuRebuildSeeder --force   # once per database: migrations do not create the menu sections
```

Run the migrate command before
`phpunit -c phpunit.regression.xml` (DB_* must point at `appgo_qa_test`).

> No GitHub Actions/CI pipeline exists in this repo yet. When one is added, its
> regression job should keep the
> `migrate --force` → `phpunit -c phpunit.regression.xml` order so CI never runs the
> guards against a stale schema.
