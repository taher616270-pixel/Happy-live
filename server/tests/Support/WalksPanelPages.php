<?php

namespace Tests\Support;

use App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest;
use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Measures what a panel page costs the database: queries, repeated query shapes (an N+1 shows as one shape run dozens of
 * times) and wall time. Shared by the report test (every page of every portal, on demand) and the budget test (the pinned
 * pages, always). The class using it must use DatabaseTransactions and FillsRows.
 *
 * A page is timed on its SECOND load, the way the screen is really used (settings and dashboards cached), over a world that has
 * rows to loop over: an empty table hides every per-row query.
 */
trait WalksPanelPages
{
    use ProvisionsAdminRbac;

    /** portal => [admin_users.type, URL prefix] */
    protected const PORTALS = [
        'admin' => ['employee', 'admin'],
    ];

    /** @var array<string, Admin> */
    protected array $perfActors = [];

    /** a feature that gives its panel accounts a territory plants it here, before the accounts are made (nothing by default) */
    protected function perfPlantAccountWorld(): void
    {
    }

    /** the extra admin_users columns a feature's portal account carries (none by default) */
    protected function perfAccountColumns(string $portal): array
    {
        return [];
    }

    /** the portals that are walked (portal => [admin_users.type, URL prefix]); a feature that owns more portals overrides this */
    protected function perfPortals(): array
    {
        return self::PORTALS;
    }

    /** a feature plants the rows its own grids loop over here, after the accounts exist (no rows by default) */
    protected function seedPerfFeatureWorld(int $n): void
    {
    }

    /**
     * The portal accounts (each a wildcard role holder), over what perfPlantAccountWorld() planted, then the world of the feature using this.
     */
    protected function seedPerfWorld(int $n = 40): void
    {
        $now = now();
        $this->perfPlantAccountWorld();

        $role = $this->adminRoleId('administrator');
        $permission = DB::table('admin_permissions')->where('slug', '*-perf')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'All perf', 'slug' => '*-perf', 'http_method' => '', 'http_path' => '*', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission, 'created_at' => $now, 'updated_at' => $now]);

        // ONE password hash for every actor: the panel binds a session to the password digest of the account that opened it
        // (PanelSessionBinding), and the walker reuses one session for all of them. A hash per account (bcrypt salts) logged the next
        // actor out - to its portal's login page - whenever an earlier page had opened the session.
        $password = bcrypt('x');
        foreach ($this->perfPortals() as $portal => [$type]) {
            $id = (int) DB::table('admin_users')->insertGetId([
                'email' => 'perf-' . $portal . '-' . uniqid(), 'password' => $password, 'name' => 'PERF ' . $portal, 'type' => $type,
                'created_at' => $now, 'updated_at' => $now,
            ] + $this->perfAccountColumns($portal));
            DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            $this->perfActors[$portal] = Admin::findOrFail($id);
        }

        $this->seedPerfFeatureWorld($n);
    }

    /**
     * GET paths of one portal that are plain pages (no route parameter), minus those that end a session or change something.
     *
     * @return list<string>
     */
    protected function perfPagesOf(string $portal): array
    {
        $prefix = $this->perfPortals()[$portal][1];
        $skip = '~(logout|log-out|delete|destroy|restore|truncate|migrate|seed|reset|accept|reject|sync|fix|repair|clear|flush|export|download|install|uninstall|import|upload|impersonat|login|switch|backup|artisan|restart|kick|generate|_handle_|_ignition|ajax|/api/|run$|run-page|toggle|approve|cancel|send)~i';
        $pages = [];

        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] ?? [] as $route) {
            $uri = $route->uri();
            if (($uri !== $prefix && ! str_starts_with($uri, $prefix . '/')) || str_contains($uri, '{') || preg_match($skip, $uri)) {
                continue;
            }
            $pages['/' . $uri] = true;
        }

        $pages = array_keys($pages);
        sort($pages);

        return $pages;
    }

    /**
     * What one GET costs on its second load.
     *
     * @return array{code: int, queries: int, cold_queries: int, ms: float, db_ms: float, repeated: array<string, int>, size_kb: int, final: ?string}
     */
    protected function measurePage(string $portal, string $uri): array
    {
        $this->perfAs($portal);
        $cold = $this->perfRun($uri, $coldCount);

        $this->perfAs($portal);
        $response = $this->perfRun($uri, $count, $shapes, $dbMs, $ms);

        return [
            'code' => $response->getStatusCode(),
            'queries' => $count,
            'cold_queries' => $coldCount,
            'ms' => round($ms, 1),
            'db_ms' => round($dbMs, 1),
            'repeated' => array_slice(array_filter($shapes, fn (int $times) => $times >= 4), 0, 5, true),
            'slowest' => $this->perfSlowest,
            'all_shapes' => $shapes,
            'all_sites' => $this->perfSites,
            'sites' => array_intersect_key($this->perfSites, array_filter($shapes, fn (int $times) => $times >= 4)),
            'size_kb' => (int) round(strlen((string) $response->getContent()) / 1024),
            'exception' => $response->getStatusCode() >= 500 ? substr((string) ($response->exception?->getMessage() ?? ''), 0, 300) . ' @ ' . basename((string) $response->exception?->getFile()) . ':' . $response->exception?->getLine() : null,
            'final' => $response->isRedirection() ? $response->headers->get('Location') : null,
        ];
    }

    private function perfAs(string $portal): void
    {
        ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->perfActors[$portal], 'admin');
    }

    /** the one DB::listen of the process: it feeds whichever run is current (a listener cannot be removed, so one is registered and re-aimed) */
    private bool $perfListening = false;

    /** @var array<string, string> query shape => the first app/ frame that issued it, of the last run */
    private array $perfSites = [];

    /** @var array<string, array<string, int>> query shape => caller => times, for a shape that ran three times or more */
    private array $perfCallers = [];

    /** @var array{0?: float, 1?: string} the slowest query of the last run: ms and SQL */
    private array $perfSlowest = [];

    /** @param  array<string, int>  $shapes */
    private function perfRun(string $uri, ?int &$count, ?array &$shapes = null, ?float &$dbMs = null, ?float &$ms = null)
    {
        $sink = ['count' => 0, 'ms' => 0.0, 'shapes' => [], 'sites' => [], 'callers' => [], 'slowest' => []];

        if (! $this->perfListening) {
            $this->perfListening = true;
            DB::listen(function ($query) {
                $sink = &$GLOBALS['__perf_sink'];
                if ($sink === null) {
                    return;
                }
                $sink['count']++;
                $sink['ms'] += $query->time;
                $shape = substr(preg_replace(['/\((?:\?,\s*)*\?\)/', '/\s+/'], ['(?...)', ' '], $query->sql), 0, 160);
                $sink['shapes'][$shape] = ($sink['shapes'][$shape] ?? 0) + 1;
                if ($query->time > ($sink['slowest'][0] ?? 0)) {
                    $sink['slowest'] = [round($query->time, 1), substr(preg_replace('/\s+/', ' ', $query->sql), 0, 300)];
                }
                // where it came from: the first time it ran, and (once it repeats) every distinct caller, so a shared query is told apart from its callers
                if (! isset($sink['sites'][$shape]) || $sink['shapes'][$shape] >= 3) {
                    $frames = [];
                    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 80) as $frame) {
                        $file = str_replace(chr(92), '/', $frame['file'] ?? '');
                        if (! str_contains($file, 'Octane') && (str_contains($file, '/backend/app/') || str_contains($file, '/backend/Modules/') || str_contains($file, '/storage/framework/views'))) {
                            $frames[] = basename($file) . ':' . ($frame['line'] ?? 0);
                        }
                        if (count($frames) === 4) {
                            break;
                        }
                    }
                    $site = implode(' < ', $frames);
                    $sink['sites'][$shape] ??= $site;
                    $sink['callers'][$shape][$site] = ($sink['callers'][$shape][$site] ?? 0) + 1;
                }
            });
        }
        $GLOBALS['__perf_sink'] = &$sink;

        $start = microtime(true);
        $response = $this->call('GET', $uri, [], [], [], ['HTTP_X_PJAX' => 'true', 'HTTP_X_PJAX_CONTAINER' => '#pjax-container']);
        $ms = (microtime(true) - $start) * 1000;

        $count = $sink['count'];
        $dbMs = $sink['ms'];
        $shapes = $sink['shapes'];
        $this->perfSites = $sink['sites'];
        $this->perfCallers = $sink['callers'];
        $this->perfSlowest = $sink['slowest'];
        arsort($shapes);
        unset($GLOBALS['__perf_sink']);
        $GLOBALS['__perf_sink'] = null;

        return $response;
    }
}
