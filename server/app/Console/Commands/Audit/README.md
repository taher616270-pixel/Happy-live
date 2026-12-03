# Refactor audit tools

Three read-mostly tools that answer one question mechanically:

> **Did moving this logic out of the controller change what the application does?**

They exist because the next phase lifts logic from controllers into shared
services under a *zero behaviour change* rule, and "the agent looked at it" is
not evidence. Each tool records a **baseline** before the change, the same tool
runs again after, and the difference is printed.

| Tool | Command | Cost | Catches |
|---|---|---|---|
| 1. Route fingerprint | `audit:route-fingerprint` | seconds | a URL now reaching a different controller/action; a route added, lost or renamed |
| 2. Query trace | `audit:query-trace` | minutes | **a scope predicate that went missing**, a query rewritten, an N+1 appearing |
| 3. Portal crawl | `audit:portal-crawl` | minutes | a screen that renders differently, or dies into laravel-admin's exception panel |

**Tool 2 is the one that matters.** Read "Why tool 2 outranks tool 3" below
before deciding to skip it.

---

## Running them

Order does not matter. What matters is that the *same* command line is used for
the "before" and "after" run — the tools compare like with like, and changing
`--limit` or `--cells` between runs makes every cell read as added/removed.

```sh
# ---- before the refactor, on a clean tree ----
php artisan audit:route-fingerprint --label=before
php artisan audit:query-trace       --label=before --limit=20
php artisan audit:portal-crawl      --label=before --limit=20 --keep-bodies

# ---- after the refactor ----
php artisan audit:route-fingerprint --label=after --compare=before
php artisan audit:query-trace       --label=after --compare=before --limit=20
php artisan audit:portal-crawl      --label=after --compare=before --limit=20 --keep-bodies
```

Exit status is `0` only when coverage cleared its floor **and** the comparison
was clean. Anything else is non-zero. `97` is special: see *Exit code 97* below.

Baselines land in `storage/app/audit/<tool>/<label>.json`. They are plain sorted
JSON, so `diff` works on them directly if you prefer it to the built-in report.

### Preconditions

- `DB_DATABASE` must be `appgo_qa_test`. Tools 2 and 3 write fixture rows and
  **refuse to start anywhere else** — that check is the difference between a
  diagnostic and an incident.
- Nothing else may be using that schema. Tools 2 and 3 take the same exclusive
  lock as `tests/regression-bootstrap.php` (`storage/framework/regression-suite.lock`), so
  they and the Regression phpunit suite refuse to overlap instead of deadlocking.
  If you see *"already running against this database"*, wait.
- Run `php artisan migrate --force` first if the schema may have drifted.

---

## How to read the result

### The coverage line comes first. Always.

```
coverage      : screens traced: 82/120 (68.3%), floor 50%
```

Read this **before** the verdict. A clean comparison over 12 of 120 cells is not
good news; it is an unanswered question wearing a green shirt. This project has
been burned by that exact shape three times — a guard reporting a clean surface
after opening a third of it, and two sweeps that refused 69 of 212 and 60 of 518
targets and still printed a pass. Every tool here therefore **fails** below 50%
coverage, and prints the reasons:

```
not inspected, by reason (counts against coverage):
  forbidden (actor lacks portal access)          36
  HTTP 302                                       2

not applicable (excluded from the denominator, listed so you can check that):
  page2: grid has no second page                 74
```

- **not inspected** — targets that should have been looked at and were not. These
  drag the ratio down.
- **not applicable** — requests with no meaning, excluded from the denominator.
  Today the only entry is asking for page 2 of a one-page grid. It is printed
  rather than hidden precisely because excluding things from a denominator is a
  power worth watching.

### Tool 1 — route fingerprint

```
fingerprint : sha256:5e2d3f...
ROUTE TABLE IDENTICAL - every uri, method, controller, action, name and domain matches.
```

The fingerprint covers `(uri, methods, controller, action, name, domain)`.
Coverage floor is **100%** — the JSON must contain every route the router holds.

A drift report names the route and the field:

```
~ GET|HEAD |admin/users
    controller  'App\Admin\Controllers\UserController' -> 'App\Admin\Controllers\UserGridController'
```

**Middleware is deliberately not in the fingerprint.** `route:list` prints the
*gathered* middleware, which merges the controller's constructor middleware
(`Route::gatherMiddleware()`, Route.php:1034-1036). Moving a controller body
into a service reshuffles constructors, so a middleware-inclusive hash would go
red on a refactor that changed no behaviour — and a tool that cries wolf gets
switched off. Middleware lives in a second artifact with its own diff:

```
middleware : 3 route(s) differ. NOT a failure by itself - read them.
```

That is a **question for a person**, not a verdict. Use `--show-middleware-diff`
to list them. A change in the *fingerprint* is a verdict.

### Tool 2 — query trace

Per `(portal, screen, matrix cell)` it records the **multiset** of normalised SQL
statements: each distinct statement with how many times it ran. A multiset, not
a sequence, because eager-load ordering is not stable between runs.

```
~ tenant | tenant/ag/users | plain
    GONE   x1  select count(*) as aggregate from `users` where `is_host` = ? and `area_id` = ? -- [1, 7]
    NEW    x1  select count(*) as aggregate from `users` where `is_host` = ? -- [1]
```

**`GONE` is the alarm.** The example above is the failure this whole exercise is
built around: the area scope left the query. An account scoped to areas would now see
every area's rows, and no screenshot and no status code would show it.

Other shapes:
- `NEW` + `GONE` together — a query was rewritten. Read both sides.
- `COUNT x2 -> x40` — an N+1 appeared (or disappeared).
- `status 200 -> 403` — a permission gate attached itself to the screen. Refused
  cells are recorded for exactly this reason.

### Tool 3 — portal crawl

Stores a sha256 of the normalised body plus status, byte length, `<title>` and
whether laravel-admin's exception panel is present.

```
~ admin | admin/users | plain
    bytes  184213 -> 181044
    panel  false -> true
```

`panel true` means the screen answered **200 while showing nothing** —
`Form::render()` and `Grid::render()` catch `\Exception` and substitute
`admin::partials.exception`. Under a customer's `APP_DEBUG=false` that panel is
not even printed and the screen is simply blank. The tools force `app.debug` on,
or they would be looking for a marker the framework refuses to emit.

When only the hash moves, re-run both labels with `--keep-bodies` and diff
`storage/app/audit/portal-crawl/bodies/<label>/`.

### Why tool 2 outranks tool 3

`appgo_qa_test` has rows in roughly 39 of its 403 tables, and no meaningful spread
of areas. A grid that lost `where area_id = 7` renders **the same empty
table** as one that kept it, so the HTML hash matches and tool 3 says clean.
The query text does not depend on the data: the missing predicate is visible on
an empty table, a full one, or a single-area one.

If you only have time for one tool, run tool 2.

---

## Exit code 97

```
AUDIT ABORTED: the process ended before the tool finished.
```

The process was killed by a bare `exit`. `Encore\Admin\Middleware\Pjax::respond()`
ends in one (`vendor/encore/laravel-admin/src/Middleware/Pjax.php:56`), and it is
reached from two places:

- `Auth/Permission.php:93` on a permission denial — avoided by forcing
  `admin.check_route_permission=false` and by sending `X-Requested-With`, which
  routes denials to `abort(403)` instead;
- `Grid/Model.php:435` when the requested page exceeds the last page — avoided by
  gating the `page2` cell on the grid actually advertising a second page.

Without the guard that produces 97, such a run ends with **exit status 0** and no
verdict, which reads as a pass. If you see 97: no baseline was written and
nothing was proven. Re-run.

**This is a CLI-only trap.** These tools run via `php artisan audit:*`, a plain
PHP process with no Swoole runtime, so `exit` here is a real, unconvertible
process exit — the guard above is the only way to detect it, and still
applies exactly as described.

Real admin traffic reaches the same two call sites through Octane/Swoole
instead, where `exit` becomes a catchable `Swoole\ExitException` rather than
ending the worker. Left uncaught, that
exception unwound past the point where `Pjax::respond()` had already
`->send()`-echoed the real body, and Laravel's own handler rendered a second,
unrelated "500 Server Error" page on top of it — the client received both
documents concatenated under status 500, with any `Location` header gone.
`App\Http\Middleware\RecoverPjaxExitResponse` now catches that exception and
rebuilds the real response (redirect for the page-overflow case, a 403 error
page for the denial case) instead of letting Octane graft a generic error
page onto it. That fix has no effect here: the CLI crawler never runs inside
an Octane worker, so `Swoole\ExitException` is never what it hits.

---

## What was deliberately not normalised

The normaliser erases timestamps, unix epochs, uids, long hex, CSRF tokens,
pjax markers, nonces and asset versions. It does **not** blanket-normalise
integers, because `where area_id = 7` is the signal, not the noise.

Small numbers are never substituted even when they are a fixture id
(`Normalizer::MIN_SUBSTITUTABLE_NUMBER`). That rule was written after a run
against a freshly emptied `admin_permissions` got id `1` back and produced a
trace full of `limit <PROBE_PERMISSION_ID>`, `is_host = <PROBE_PERMISSION_ID>`
and the IP `127.0.0.<PROBE_PERMISSION_ID>` — the tool erasing the evidence it
exists to preserve. Fixture rows are now reused under fixed e-mails
(`audit-probe-<portal>@probe.invalid`) so their ids are stable and need no substitution at all.

Those fixture rows are intentionally **left in the database**:

```sql
delete from admin_users where email like 'audit-probe-%';
delete from admin_permissions where slug = '*-audit-probe';
```

Deleting them between runs would hand the next run a different auto-increment id,
and a changed id changes bound values in every query carrying it — a difference
between two runs of identical code, which is the false alarm these tools exist to
avoid.

---

## Trusting a tool before trusting its verdict

A tool that reports "no change" has to be able to report a change. Two things
back that up:

1. `tests/Unit/Audit/` — 27 tests, no database, run in under a second:
   ```sh
   ./vendor/bin/phpunit --no-coverage tests/Unit/Audit
   ```
   They assert the normaliser erases what varies, **preserves scope literals**,
   and that a dropped `area_id` predicate still changes the recorded text;
   that the coverage floor fails below 50% and on zero targets; that the
   fingerprint moves when a route is repointed; and that the `page2` cell is
   refused unless a second page exists.

2. **Run each tool twice on an unchanged tree.** Any tool that reports a
   difference between two identical runs is not ready — fix the normalisation,
   do not lower the bar. This is the acceptance gate the tools shipped against.

---

## Known limits

- **Only parameterless GET routes are walked.** A route with a required `{id}`
  is skipped: there is no generic way to know which table an arbitrary id
  belongs to. Write a targeted test for those.
- **Empty grids hide row-rendering bugs.** A column callback or row action runs
  once per row, so an empty table never executes it. `/admin/item-job/{id}`
  was exactly that shape and invisible on an empty database. Closing this needs a
  fixture per resource, not a crawler.
- **Session-ending and mutating paths are skipped by segment**
  (`logout`, `delete`, `export`, …). `a logout link` once ended a sweep at
  screen 348 of 523 and the remaining 170 were counted as neither broken nor
  checked. The actor is now re-attached before every request as well.
- **The QA schema is shared.** If another agent is running migrations, runs will
  disagree for reasons that have nothing to do with the code. Check the coverage
  line and the skip reasons before believing a drift report.
