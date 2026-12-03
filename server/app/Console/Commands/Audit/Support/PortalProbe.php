<?php

namespace App\Console\Commands\Audit\Support;

use App\Models\Admin;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs in to an admin portal and issues requests through the real HTTP kernel.
 *
 * Shared by the query-trace tool and the HTML-crawl tool, because everything
 * hard about walking this panel is the same for both, and every one of the
 * defences below is here because the undefended version produced a confident
 * wrong answer first.
 *
 * The five ways this walk lies to you
 * -----------------------------------
 * 1. A permission denial calls exit().
 *    Encore\Admin\Auth\Permission::error() hands off to
 *    Encore\Admin\Middleware\Pjax::respond(), which ends
 *
 *        (new static())->handle(Request::capture(), $next)->send();
 *        exit;
 *
 *    (vendor/encore/laravel-admin/src/Middleware/Pjax.php:50-57). One screen
 *    the actor cannot see therefore kills the process mid-walk, prints a page
 *    to stdout, and returns exit status 0 - which every caller reads as
 *    success. Two defences: check_route_permission is turned off so the denial
 *    is not reached, and a shutdown guard (see arm()) converts the bare exit
 *    into a non-zero status with an explanation. The second one matters because
 *    the first only covers the paths that go through that middleware.
 *
 * 2. Requests are declared XHR.
 *    Pjax::handle() only rewrites a response it considers pjax. Sending
 *    X-Requested-With keeps laravel-admin on its ajax branch and away from the
 *    full-page redirect dance. Note for anyone porting this into a test class:
 *    MakesHttpRequests::call() ignores withHeaders() for this, and the header
 *    has to be passed in the $server array as HTTP_X_REQUESTED_WITH. Here the
 *    request is built directly, so it goes in $server either way.
 *
 * 3. Two independent rate limiters answer 429.
 *    App\Http\Middleware\AdminAccessControl allows 30 requests per IP per
 *    minute behind the cache key admin_access:<ip>, and Laravel's own
 *    ThrottleRequests sits on the same routes. Disabling one leaves the other:
 *    an earlier walk of the preview stack came back with 140 of 212 screens
 *    at 429, counted as neither broken nor checked. Both are neutralised here,
 *    and both are cache-backed rather than database-backed, so removing them
 *    does not perturb the query trace.
 *
 * 4. The walk can sign itself out.
 *    a panel's logout link ended a previous sweep's session at screen 348 of
 *    523; the remaining 170 answered 302 to the login page and were skipped
 *    silently. Logout-shaped paths are refused, and the actor is re-attached to
 *    the guard before every single request so one missed path cannot blind the
 *    rest of the run.
 *
 * 5. A broken screen answers 200.
 *    Form::render() and Grid::render() catch \Exception and substitute
 *    admin::partials.exception, so the page is 200 with a normal layout. That
 *    partial is wrapped in `@if(... && config('app.debug') == true)`, so under
 *    APP_DEBUG=false - production - it renders as the empty string and the
 *    screen is blank with nothing to find. app.debug is forced on here, or the
 *    probe would be inspecting a build that cannot answer the question.
 *
 * Where it is allowed to run
 * --------------------------
 * The probe inserts fixture rows into admin_users and the RBAC pivots, so it
 * refuses any database whose name is not the QA schema. This is the difference
 * between a diagnostic and an incident.
 */
final class PortalProbe
{
    /**
     * Only schemas named like this may be written to. A single name forced
     * every audit onto one database, so parallel merges queued behind each
     * other for the gate that matters most; a QA schema is still the only
     * thing this will touch.
     */
    private const ALLOWED_DATABASE_PATTERN = '/^appgo_qa(_|$)/';

    /** admin_users.type accepted by each portal's EnsureAdminPortalType. */
    public const PORTAL_TYPES = [
        'admin'   => 'employee',
    ];

    /**
     * GET paths that must not be opened: they end the session or they mutate.
     * Matched as whole segments so `admin/charges` survives while
     * a segment such as `logout` inside `x-logout` - which an earlier prefix-only match let through, and
     * which then blinded a third of that run - does not.
     */
    private const SKIP_SEGMENTS = [
        'logout', 'delete', 'destroy', 'restore', 'truncate', 'migrate', 'seed',
        'reset', 'accept', 'reject', 'sync', 'fix', 'repair', 'clear', 'flush',
        'export', 'download', 'install', 'uninstall',
    ];

    private const SKIP_PREFIXES = ['admin/_handle_action_', 'admin/_ignition'];

    private bool $armed = false;

    private bool $finished = false;

    /** Held for the process lifetime; see acquireSuiteLock(). */
    private mixed $suiteLock = null;

    /** @var list<int> fixture admin_users ids to remove on cleanup() */
    private array $fixtureAdmins = [];

    /** @var list<int> fixture admin_permissions ids to remove on cleanup() */
    private array $fixturePermissions = [];

    private ?Admin $actor = null;

    public function __construct(private readonly string $ip = '127.0.0.1')
    {
    }

    /**
     * Take the same exclusive lock tests/regression-bootstrap.php takes.
     *
     * These tools and the Regression phpunit suite share one database and both
     * insert into admin_users / admin_role_users. The suite runs its work
     * inside DatabaseTransactions, so it holds row locks on those tables for
     * the whole of a test - and this probe's fixture cleanup then dies with
     * "1205 Lock wait timeout exceeded" on a delete of its own rows.
     *
     * That is not a hypothetical either: this exact collision happened during
     * development of these tools, and it reads as a bug in the tool rather than
     * as two runs overlapping. The bootstrap already solved it for phpunit with
     * an flock on this path; using the same file means the two systems exclude
     * each other instead of only excluding themselves.
     */
    public function acquireSuiteLock(): void
    {
        // Keyed by database and kept outside the worktree, matching the test
        // bootstraps: the database is what two runs actually contend over, so
        // runs against separate databases proceed together and a second run
        // against one waits. One global file made every audit queue behind
        // every other one, and behind every unrelated suite.
        $path = sys_get_temp_dir() . '/appgo-regression-suite-'
            . (config('database.connections.' . config('database.default') . '.database') ?: 'default')
            . '.lock';

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        $handle = fopen($path, 'c');

        if ($handle === false) {
            throw new RuntimeException("Cannot open the QA suite lock at {$path}.");
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException(
                'The Regression suite or another audit tool is already running against this database.' . PHP_EOL
                . 'They share one MySQL schema and both write admin_users / admin_role_users, so a' . PHP_EOL
                . 'second run deadlocks the first and reports the deadlock as its own failure.' . PHP_EOL
                . 'Wait for the other run to finish, then start this one.'
            );
        }

        $this->suiteLock = $handle;
    }

    public function assertSafeDatabase(): void
    {
        $database = (string) DB::connection()->getDatabaseName();

        if (! preg_match(self::ALLOWED_DATABASE_PATTERN, $database)) {
            throw new RuntimeException(
                "Refusing to run: this tool writes fixture rows and the connected database is '{$database}'. "
                . 'Only a schema named appgo_qa or appgo_qa_<something> may be written to. '
                . 'Point DB_DATABASE at a QA schema before running an audit tool.'
            );
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException(
                'These tools compare real query text and real rendered HTML, so they need the '
                . 'MySQL schema the product runs on. Current driver: ' . DB::connection()->getDriverName()
            );
        }

        // A run that is killed part-way leaves its transaction holding locks on
        // admin_role_users / admin_roles, and the next run then blocks for the
        // server default (50s) on its own fixture insert before dying with
        // "1205 Lock wait timeout". Failing in five seconds turns a mysterious
        // hang into a message you can act on: kill the sleeping appgo_qa
        // connections and start again.
        DB::statement('SET SESSION innodb_lock_wait_timeout = 5');
    }

    /**
     * Put the process into a state where a walk means something, and install
     * the guard that stops a silent exit from reading as success.
     */
    public function arm(): void
    {
        if ($this->armed) {
            return;
        }

        // A full --limit=0 walk issues thousands of simulated requests inside
        // one long-lived CLI process, and PHP's ordinary 512M web-request
        // ceiling was never sized for that: admin alone (512 screens x 3
        // cells) exhausted it at cell 1359/1530 with a bare
        // "Allowed memory size exhausted" fatal - same failure shape as the
        // Pjax exit(), a silent-looking abort with no baseline written. This
        // is a CLI-only diagnostic tool, so raise its own ceiling rather than
        // the application's.
        //
        // 2G, not higher: this box had ~0.7G free when that fatal was measured,
        // and this tool is meant for ONE audit process at a time (that is what
        // the suite lock enforces). 2G comfortably clears the observed admin
        // walk without assuming headroom this machine doesn't have. If a
        // future surface is bigger and needs raising further, raise it with a
        // measurement of free memory at the time, not by guessing - several
        // of these run concurrently (one per QA database) will add up fast.
        ini_set('memory_limit', '2G');

        // Trap 5: without this the exception panel is the empty string.
        config(['app.debug' => true]);

        // Trap 1: keeps the denial path - and its exit() - out of reach.
        config(['admin.check_route_permission' => false]);

        // Trap 3, limiter B. Duck-typed passthrough resolved by the pipeline in
        // place of the real middleware. Cache-backed, so the query trace is
        // unaffected by its absence.
        $passthrough = new class
        {
            public function handle($request, $next, ...$parameters)
            {
                return $next($request);
            }
        };

        app()->instance(ThrottleRequests::class, $passthrough);
        app()->instance(\App\Http\Middleware\AdminAccessControl::class, $passthrough);

        // Trap 1, second half. Pjax::respond() exits with status 0 and PHP
        // reports success. A shutdown function is the only place left to speak.
        register_shutdown_function(function (): void {
            if ($this->finished) {
                return;
            }

            fwrite(STDERR, PHP_EOL
                . '=========================================================================' . PHP_EOL
                . 'AUDIT ABORTED: the process ended before the tool finished.' . PHP_EOL
                . PHP_EOL
                . 'The usual cause is Encore\\Admin\\Middleware\\Pjax::respond(), which ends in' . PHP_EOL
                . 'a bare exit() (vendor/encore/laravel-admin/src/Middleware/Pjax.php:56) and' . PHP_EOL
                . 'would otherwise leave this run looking like a clean pass with status 0.' . PHP_EOL
                . PHP_EOL
                . 'No baseline was written. Nothing about the surface was proven.' . PHP_EOL
                . '=========================================================================' . PHP_EOL);

            exit(97);
        });

        $this->armed = true;
    }

    /** Call once the tool has genuinely completed, so the guard stands down. */
    public function finish(): void
    {
        $this->finished = true;
    }

    /**
     * A platform admin of the type this portal demands, with a role and a
     * wildcard permission. Same shape the existing sweep uses; the type varies
     * because EnsureAdminPortalType gates each portal on it.
     */
    public function loginAs(string $portal): Admin
    {
        // the panels the installed features registered name their own primary type (AuthenticateWeb::registerPortal)
        $type = self::PORTAL_TYPES[$portal] ?? \App\Http\Middleware\AuthenticateWeb::primaryTypeOf($portal) ?? throw new RuntimeException("Unknown portal '{$portal}'.");

        // A FIXED e-mail, not a random one, so the row keeps the same id from
        // run to run. That is what makes two runs comparable without having to
        // erase the id from the trace - and erasing it is exactly what went
        // wrong once already (see Normalizer::MIN_SUBSTITUTABLE_NUMBER).
        $email = 'audit-probe-' . $portal . '@probe.invalid';

        $adminId = (int) DB::table('admin_users')->where('email', $email)->value('id');

        if ($adminId === 0) {
            $adminId = (int) DB::table('admin_users')->insertGetId([
                'email'      => $email,
                'password'   => bcrypt('audit-probe'),
                'name'       => 'AUDIT-PROBE',
                'type'       => $type,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            // The portal gate reads `type` on every request, and the row may
            // have been created for a different portal on an earlier run.
            DB::table('admin_users')->where('id', $adminId)->update(['type' => $type]);
        }

        $this->fixtureAdmins[] = $adminId;

        $roleId = $this->roleId('administrator');
        $permissionId = $this->permissionId('*-audit-probe');

        $this->fixturePermissions[] = $permissionId;

        // Pivots carry no unique index, so a blind insert would add a duplicate
        // row on every run and slowly change the query results being compared.
        $this->attach('admin_role_users', ['role_id' => $roleId, 'user_id' => $adminId]);
        $this->attach('admin_role_permissions', ['role_id' => $roleId, 'permission_id' => $permissionId]);

        $admin = Admin::find($adminId);

        if (! $admin) {
            throw new RuntimeException('Fixture admin was inserted but could not be loaded.');
        }

        return $this->actor = $admin;
    }

    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'        => 'Audit probe',
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '*',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    /** @param  array<string, int>  $keys */
    private function attach(string $table, array $keys): void
    {
        if (DB::table($table)->where($keys)->exists()) {
            return;
        }

        DB::table($table)->insert($keys + ['created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * admin_roles.slug is UNIQUE and the super roles ship via migrations, so a
     * blind insert dies 1062 on every real database. Reuse when present.
     * (Same reasoning as Tests\Concerns\ProvisionsAdminRbac, which cannot be
     * used from a console command.)
     */
    private function roleId(string $slug): int
    {
        $existing = DB::table('admin_roles')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_roles')->insertGetId([
            'name'       => ucfirst($slug),
            'slug'       => $slug,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Bring the process to the same starting state every run, then throw away
     * one request.
     *
     * Both halves are here because of measured, reproducible differences
     * between two runs of identical code:
     *
     *   Cache. The file cache survives between runs, so a `settings` lookup
     *   that was a query in the first run is a cache hit in the second. Two
     *   runs of the same code then differ by a handful of
     *   `select value from settings where key = ?` statements. Flushing first
     *   makes every run start cold and warm in the same order. (RegressionTestCase
     *   flushes for the same reason, in every setUp.)
     *
     *   First-visit writes. Opening the dashboard for the first time inserts
     *   into `ips` for this (ip, uid) pair. The second run finds the row and
     *   issues no insert - so run 1 and run 2 disagree on exactly one
     *   statement, forever, on a codebase nobody touched. One discarded
     *   request pays that cost before recording starts.
     *
     * The discarded request is not skipped when it fails: if the portal is
     * unreachable the walk is about to discover that anyway.
     */
    public function stabilise(string $portal): void
    {
        Cache::flush();

        try {
            $this->get($portal);
        } catch (\Throwable) {
            // A portal whose root will not open is the walk's problem to
            // report, not this method's.
        }
    }

    /**
     * One GET through the real kernel, with the actor re-attached first.
     *
     * Trap 4: re-attaching on every request - rather than once at the top - is
     * what stops a single session-ending path from turning the rest of the walk
     * into unexamined redirects.
     */
    public function get(string $path, array $query = []): Response
    {
        if (! $this->actor) {
            throw new RuntimeException('PortalProbe::get() called before loginAs().');
        }

        auth()->guard('admin')->setUser($this->actor);

        // Trap 3, limiter A: drop only this counter rather than flushing the
        // whole cache, which several screens read their feature flags from.
        Cache::forget('admin_access:' . $this->ip);

        $request = Request::create(
            '/' . ltrim($path, '/'),
            'GET',
            $query,
            [],
            [],
            [
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                'HTTP_ACCEPT'           => 'text/html,application/xhtml+xml',
                'REMOTE_ADDR'           => $this->ip,
            ]
        );

        /** @var HttpKernel $kernel */
        $kernel = app(HttpKernel::class);

        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    /**
     * Parameterless GET screens under a portal prefix.
     *
     * Routes carrying a required {id} are out of scope: there is no generic way
     * to know which table an arbitrary id belongs to. Optional {id?} segments
     * are served without them, so those are kept.
     *
     * @return list<string>
     */
    public function screensUnder(string $prefix): array
    {
        $paths = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $uri = $route->uri();

            if ($uri !== $prefix && ! str_starts_with($uri, $prefix . '/')) {
                continue;
            }

            if (preg_match('/\{[^}?]+\}/', $uri)) {
                continue;
            }

            $uri = str_replace(['{', '}', '?'], '', $uri);

            if ($this->isSkipped($uri)) {
                continue;
            }

            $paths[$uri] = true;
        }

        $paths = array_keys($paths);
        sort($paths);

        return $paths;
    }

    public function isSkipped(string $uri): bool
    {
        foreach (self::SKIP_PREFIXES as $p) {
            if (str_starts_with($uri, $p)) {
                return true;
            }
        }

        foreach (explode('/', $uri) as $segment) {
            foreach (self::SKIP_SEGMENTS as $word) {
                if ($segment === $word
                    || str_starts_with($segment, $word . '-')
                    || str_ends_with($segment, '-' . $word)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The fixture's own ids, so the normaliser can erase them from output. */
    public function registerRunScopedValues(Normalizer $normalizer): void
    {
        foreach ($this->fixtureAdmins as $id) {
            $normalizer->addRunScopedValue($id, '<PROBE_ADMIN_ID>');
        }

        foreach ($this->fixturePermissions as $id) {
            $normalizer->addRunScopedValue($id, '<PROBE_PERMISSION_ID>');
        }

        if ($this->actor) {
            $normalizer->addRunScopedValue($this->actor->email, '<PROBE_EMAIL>');
        }
    }

    /**
     * Release the actor. The fixture ROWS are deliberately left in place.
     *
     * Deleting them would hand the next run a different auto-increment id, and
     * a changed id changes the bound values in every query that carries it -
     * which is a difference between two runs of identical code, i.e. exactly
     * the false alarm these tools exist to avoid. The alternative, erasing the
     * id during normalisation, was tried and is worse: on an empty
     * admin_permissions table the id is 1, and erasing 1 erases `limit 1` and
     * `is_host = 1` along with it.
     *
     * The cost is bounded and legible: at most one row per portal in
     * admin_users plus one row in admin_permissions, all named `audit-probe*`,
     * in the QA schema only. Remove them by hand with
     *
     *     delete from admin_users where email like 'audit-probe-%';
     *     delete from admin_permissions where slug = '*-audit-probe';
     *
     * Anything the walked screens wrote themselves (operation logs, last-seen
     * stamps) is also left alone: that is real behaviour, and the query trace
     * is supposed to show it.
     *
     * Never throws: by the time this runs the measurement is complete, and
     * losing it over housekeeping would be the wrong trade.
     *
     * @return string|null a warning to print, or null when nothing went wrong
     */
    public function cleanup(): ?string
    {
        $this->fixtureAdmins = [];
        $this->fixturePermissions = [];
        $this->actor = null;

        return null;
    }

    public static function isLoginRedirect(Response $response): bool
    {
        return $response->getStatusCode() === 302
            && str_contains((string) $response->headers->get('Location'), 'login');
    }
}
