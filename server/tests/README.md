# Running the backend tests

The suite is destructive. Several tests run `migrate:fresh` and some feature
tests drop `users` and their own tables. So:

- one fixed test database: `appgo_test`, or `appgo_test_<suffix>` when `TEST_DB_SUFFIX=<suffix>` is set in the environment or `.env.testing` (several runs on one MySQL server); `tests/bootstrap.php` refuses any other `appgo_test*` name
- `.env` and `.env.testing` must name TWO DIFFERENT databases; the bootstrap aborts
  with "THE TEST SUITE WOULD DESTROY YOUR DATABASE" otherwise
- one run per database at a time (a second one stops with "ANOTHER TEST RUN IS ALREADY USING THIS DATABASE")
- never run `phpunit` with no path (ChatPhase tests wipe the schema, #326); give a directory or file, or `--testsuite Unit,Feature`
- run phpunit with `</dev/null` inside shell loops (it reads stdin and ends the loop)

## Prepare a clean test database (one step)

```
TEST_DB_SUFFIX=<suffix> sh tests/prepare-db.sh   # without the variable: database appgo_test
```

It sets `.env.testing` to that database, creates it, runs `migrate`, seeds
`AdminMenuRebuildSeeder` and reports missing base tables. It is idempotent
and never drops anything. A fresh `git worktree` has no `.env`/`.env.testing`: the
script creates them from the example files, you still have to put the DB password in.

Pending migrations are also refused by the bootstrap itself, so a stale database
cannot silently skip tests.

## The base suite, the one way to run it (the published copy)

Run it on the export, the tree the buyer gets, with the PHP the base needs (8.3 or newer):

```
php tools/export-base.php <dir>            # then, in <dir>: composer install, create .env and .env.testing (two databases)
TEST_DB_SUFFIX=<suffix> APP_ENV=testing php -d memory_limit=2G artisan migrate:fresh --seed --force
TEST_DB_SUFFIX=<suffix> php -d memory_limit=2G vendor/bin/phpunit --testsuite Unit,Feature --no-progress </dev/null
```

Then the API contract: `php -d memory_limit=2G vendor/bin/phpunit tests/Integration/ApiContract --no-progress </dev/null`.

Expect 2933 tests (Unit + Feature) and 4 (ApiContract) as of 2026-11-14, 0 failures, 0 skipped (`failOnSkipped` is on, so a test that cannot run is a failure, never a silent skip). The number moves with the base: the count that matters is 0 failures. What the run needs on the machine:

- `ADMIN_EMAIL` (a valid address) and `ADMIN_INITIAL_PASSWORD` in `.env` and `.env.testing`: the seeder refuses to run without them.
- `node` (18 or newer) on the PATH: `NavigateParamSelectTest`, `PwaTest`, `AdminBellServiceWorkerTest` and `BrowserPushRegistrationTest` run small JavaScript harnesses; without it they fail with "'node' is not recognized".
- a MySQL user that may `CREATE DATABASE`: `BaseOnlyServesItsAppTest` migrates and seeds a scratch database of its own and drops it again.

### Which tests ship with the base

The published tree has no `Modules/` and no feature. A test that opens a file of a feature, loads its class, or counts what the features declare is red there, so every such test carries a PHPUnit group (the list is `tests/baselines/base-export-excluded-groups.json`; `tools/export-base.php` applies it and prints how many files it dropped):

- `monorepo`: a check across the whole repository (the ratchets over every module's files, the changelog and signature checks, the baselines of the features). It runs here, in the full repository, and is not shipped.
- `needs-features`: a test of the base that uses a real feature as its fixture (the notification types of `customer_service`, the permission types a position of `bd` brings, ...). It belongs with that feature's own tests or on a fixture module; it runs here and is not shipped.

The tests of the feature commands (install, upgrade, remove, verify, open) do not need a real feature: `tests/Concerns/UsesAFixtureFeature.php` writes a fixture feature into a throw-away folder and points `features.modules_path` and the statuses file at it.

A group on the test class keeps the whole file out of the export; a group on one test method keeps that method from running in the published `phpunit.xml` (the file stays). `tests/Unit/Testing/BaseTestsNeedNoModulesRatchetTest.php` fails when a new test names `Modules/` and has neither group nor an entry in `tests/baselines/base-tests-modules-ratchet.json` (the entries are tests that only build a fixture tree of their own; the list only goes down). In the full repository nothing is excluded: `--testsuite Unit,Feature` runs the grouped tests too.

### A test that needs another feature carries `needs:<Module>`, it does not skip

`phpunit.xml` has `failOnSkipped`, so a test that skips itself (`requireFeatures('Vip')`, `needsFeatures(...)`, `$needsFeatures = [...]`, the trait `RequiresTheStore`) turns the CI of ONE feature, or the install of a buyer who has not the other feature, red. The test says what it needs with a group instead, on its class or on the one method that asks:

```php
#[\PHPUnit\Framework\Attributes\Group('needs:Vip')]
final class VipRowsTest extends TestCase { ... }
```

and the run leaves the groups of the missing features out before it starts, so nothing runs and nothing is skipped:

```
vendor/bin/phpunit $(php tools/test-groups.php) Modules/Mall/Tests      # --exclude-group needs:Vip,needs:Gifts,...
php tools/test-groups.php --format=list|json                              # one group per line / {"installed":[...],"excluded":[...]}
php tools/test-groups.php --ask=A,B --root=<dir>                          # answer for modules no test names yet / another application
php tools/test-groups.php --no-boot --statuses=<modules_statuses.json>    # no application start: files only, the registry's refusals are not seen
```

The tool starts the application (no database is read) and asks what the tests ask: `Module::has` + `Module::isEnabled` (through `FeatureActivator`, so `MODULES_STATUSES_FILE` is honoured) and `FeatureRegistry::make()->failed()`. A feature that is switched on but refused by the registry (a requirement that is not there, a bad signature, a broken manifest) is NOT there, and its groups are left out. The modules it answers for are the ones some test names in a `needs:` group. The helper's skip stays in the test as the second line of defence. A test of `Modules/X/Tests` that asks for X itself needs no group. CI (`ops/ci/ci-feature.sh`, `ci-base.sh`) and `heavy.sh` / `remote-test.sh` pass `$(php tools/test-groups.php)` to phpunit (`TEST_GROUPS=off` turns it off; a run that names `--exclude-group` itself is left alone).

`tests/Unit/Testing/TestsThatNeedFeaturesCarryTheirGroupRatchetTest.php` fails on a test file that asks for a feature with no group of it. It reads `requireFeatures(...)`, `needsFeatures(...)`, `$needsFeatures` (arrays, `array()`, class constants), `Module::has/isEnabled/find('X')` in a file that skips, the helpers and traits of the support files that skip, and the group as an attribute, a method attribute or a docblock tag (never inside a string or a comment). What it cannot name a module for (a variable, a helper that skips for a table, a route or a view, a trait that skips) is `outOfCoverage` in `tests/baselines/tests-need-features-group-ratchet.json`: any `needs:` group in the file covers it, and until then it is listed so that no test escapes silently. The rest of the baseline (`files`, file => modules) holds the tests that have not been turned over yet; the owner of the feature adds the groups in a card and takes the row out (a row that is already done is a failure too, and the total may not pass `ceiling`: the list only goes down).
Two things look like test failures and are not:

- Several tests run `migrate:fresh --seed` themselves. If the seeding aborts (an unreadable `modules_statuses.json` did, once: the bootstrap wrote `[]`, which `ModuleStatuses` refuses), the database is left unseeded and a LATER test reports a wrong language ("Your account is suspended" instead of the Arabic title). Fix the first error; the later one goes away.
- A database named anything but `appgo_test[_<suffix>]` / `appgo_suite[_<suffix>]` makes `LeavesTheDatabaseAsItFoundIt` refuse to start (the feature suites that use it fail at once).

## Manual step before publishing: the clone gate

Not a phpunit test. A copy that is committed with `git add -A` must still serve the panel's own assets, so:

```
sh tools/clone-gate.sh <tag> <port>   # export -> git init/add/commit -> git clone -> composer install in the clone -> migrate/seed -> serve
```

Every asset the login page asks for (and `/js/laravel_admin.js`, `/js/panel-kit.js`, `/images/brand-placeholder.svg`) must answer 200, and the
script prints `git ls-files -ci --exclude-standard` (it must print nothing). Edit the paths at the top of the script for your machine.

## What the script does NOT cover

- A feature's own tests (`Modules/<Feature>/Tests`) need that feature installed; some drop their own tables on the connected
  database: run those on their own database.
- Modules with no `*Test.php` files print "No tests executed" and exit 1: expected.

## Which phpunit config

| What | Command |
|---|---|
| Unit + Feature (not Regression) | `php -d memory_limit=2G vendor/phpunit/phpunit/phpunit tests/Unit/<dir>` or `tests/Feature/<dir>`, one directory at a time |
| Regression | `phpunit -c phpunit.regression.xml` |
| Whole project | split by directory; a single process of 11k tests runs out of memory / fails in a cascade |
