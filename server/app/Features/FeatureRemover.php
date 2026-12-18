<?php

declare(strict_types=1);

namespace App\Features;

use App\Services\Notifications\NotificationTemplates;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `feature:remove`. A removal DETACHES: it closes the app_features row (the gate answers 404 at once) and
 * switches the module off (its routes, schedules, queue consumers and listeners are no longer registered on the
 * next boot). It never runs a DDL statement and never deletes data: the feature's tables, columns, rows, settings and
 * migration records stay as they are, and the plan prints exactly what stays (the data fate report). What it does delete
 * is the panel the feature planted: its menu rows (and the role links to them), its permissions, and the ownership records
 * of both in feature_panel_rows; a reinstall plants them again. A switch, menu row or permission that a feature which stays still carries (an
 * add-on taken into its parent: legacy_switches, the same uri, the same permission key) is not closed or deleted.
 *
 * plan() is read-only and is what the dry-run prints. apply() plans again under the caller's lock and refuses if
 * anything is blocking, so a removal can never run on a stale plan.
 */
final class FeatureRemover
{
    public function __construct(
        private readonly string $modulesPath,
        private readonly string $statusesFile,
        private readonly ?string $cacheFile = null,
    ) {
    }

    /**
     * @return array{slug:string,cascade:bool,order:string[],steps:array<string,array>,errors:string[],warnings:string[]}
     *   steps[slug] = {module, app_switch, dependents, preflight, accept, queues, schedules, routes, notes, data}
     */
    public function plan(string $wanted, bool $cascade = false): array
    {
        $registry = $this->registry();
        $slug = $this->resolve($registry, $wanted);
        if ($slug === null) {
            $why = $registry->failed()[$wanted] ?? null;

            return ['slug' => $wanted, 'cascade' => $cascade, 'order' => [], 'steps' => [], 'warnings' => [], 'errors' => [
                "'{$wanted}' is not an installed (enabled) feature" . ($why !== null ? " - it failed to load: {$why}" : '') . '.',
            ]];
        }

        // the feature plus (with --cascade) everything that cannot work without it, dependents first
        $set = [$slug => true];
        $queue = [$slug];
        while ($queue !== []) {
            $cur = array_shift($queue);
            foreach ($registry->dependents($cur) as $d) {
                if (! isset($set[$d])) {
                    $set[$d] = true;
                    $queue[] = $d;
                }
            }
        }
        $errors = [];
        $others = array_values(array_diff(array_keys($set), [$slug]));
        if ($others !== [] && ! $cascade) {
            $errors[] = "cannot remove '{$slug}': " . implode(', ', $others) . ' cannot work without it. Remove them first, or add --cascade to remove them too (children first).';
        }
        $order = array_values(array_filter(array_reverse($registry->order()), fn ($s) => isset($set[$s])));
        if (! $cascade) {
            $order = [$slug];
        }

        $steps = [];
        $warnings = [];
        foreach ($order as $s) {
            $m = $registry->get($s);
            if ($m === null) {
                continue;
            }
            $step = [
                'module' => (string) $m['module'],
                'app_switch' => is_string($m['app_switch'] ?? null) ? $m['app_switch'] : $s,
                'switch_kept_for' => null,
                'dependents' => $registry->dependents($s),
                'preflight' => [],
                'accept' => [],
                'queues' => [],
                'schedules' => [],
                'routes' => [],
                'notes' => [],
                'data' => $this->dataFate($m),
            ];

            // a switch a staying feature carries too (its app_switch, or a legacy_switches entry: an add-on it took in) stays open
            foreach ($registry->all() as $other => $om) {
                if (! in_array($other, $order, true)
                    && (($om['app_switch'] ?? $other) === $step['app_switch'] || in_array($step['app_switch'], (array) ($om['legacy_switches'] ?? []), true))) {
                    $step['switch_kept_for'] = (string) $other;
                    break;
                }
            }

            // the manifest on disk must pass the same validator as at install time BEFORE any command of it runs
            $violations = $this->violations($step['module']);
            $ns = ArtisanNamespaces::moduleNamespace($m, $step['module']) . '\\';
            foreach (ArtisanNamespaces::foreign($s, $ns) as $foreign) {
                $violations[] = ['code' => 'artisan_namespace', 'path' => 'slug', 'message' => "the slug collides with the existing artisan command '{$foreign}', which is not defined inside {$ns}"];
            }
            foreach ($violations as $x) {
                $errors[] = "{$s}: [{$x['code']}] {$x['path']} {$x['message']}";
            }

            $registered = (array) Artisan::all();
            foreach ($violations === [] ? (array) ($m['remove']['preflight'] ?? []) : [] as $p) {
                $cmd = (string) ($p['command'] ?? '');
                $blocking = ($p['blocking'] ?? true) === true;
                if (! isset($registered[$cmd])) {
                    $errors[] = "{$s}: preflight command '{$cmd}' is declared in feature.json but is not a registered artisan command";
                    $step['preflight'][] = ['command' => $cmd, 'blocking' => $blocking, 'exit' => null, 'output' => 'not registered'];
                    continue;
                }
                // only a command class that lives inside the feature's own module may run: never a core or vendor command
                if (! str_starts_with(get_class($registered[$cmd]), $ns)) {
                    $errors[] = "{$s}: preflight command '{$cmd}' is not defined by a class inside {$ns}: it will not be run";
                    $step['preflight'][] = ['command' => $cmd, 'blocking' => $blocking, 'exit' => null, 'output' => 'not a module command'];
                    continue;
                }
                try {
                    $exit = Artisan::call($cmd);
                    $out = trim(Artisan::output());
                } catch (\Throwable $e) {
                    $exit = 1;
                    $out = 'preflight crashed: ' . $e->getMessage();
                }
                $step['preflight'][] = ['command' => $cmd, 'blocking' => $blocking, 'exit' => $exit, 'output' => $out];
                if ($exit !== 0) {
                    $line = "{$s}: preflight '{$cmd}' reports pending work" . ($out !== '' ? ': ' . preg_replace('/\s+/', ' ', mb_substr($out, 0, 400)) : '');
                    if ($blocking) {
                        $errors[] = $line;
                    } else {
                        $warnings[] = $line;
                    }
                }
            }

            foreach ((array) ($m['remove']['warnings'] ?? []) as $w) {
                if (is_array($w) && is_string($w['id'] ?? null)) {
                    $step['accept'][] = ['id' => $w['id'], 'key' => (string) ($w['key'] ?? '')];
                }
            }

            foreach ((array) ($m['slots']['queues'] ?? []) as $q) {
                $name = is_array($q) ? ($q['name'] ?? null) : null;
                if (is_string($name) && $name !== '') {
                    $step['queues'][] = $name;
                    $pending = $this->pendingJobs($name);
                    if ($pending === null) {
                        $warnings[] = "{$s}: queue '{$name}' - pending jobs are not countable on this queue driver; stop its workers and let it drain before removing";
                    } elseif ($pending > 0) {
                        $errors[] = "{$s}: queue '{$name}' still holds {$pending} job(s); let it drain first";
                    }
                }
            }
            foreach ((array) ($m['slots']['schedules'] ?? []) as $sc) {
                if (is_array($sc) && is_string($sc['command'] ?? null)) {
                    $step['schedules'][] = $sc['command'];
                }
            }
            $step['routes'] = array_keys((array) ($m['slots']['routes'] ?? []));

            $checks = RemovalChecks::run($s, $m);
            $step['notes'] = $checks['notes'];
            foreach ($checks['blockers'] as $b) {
                $errors[] = "{$s}: {$b}";
            }
            $steps[$s] = $step;
        }

        return ['slug' => $slug, 'cascade' => $cascade, 'order' => $order, 'steps' => $steps, 'errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * @param string[] $accepted warning ids the buyer accepted on the command line
     * @return array{removed:string[],closed:string[],restart:array<string,string[]>}
     */
    public function apply(string $wanted, bool $cascade, array $accepted = []): array
    {
        $plan = $this->plan($wanted, $cascade);
        if ($plan['errors'] !== []) {
            throw new FeatureInstallRefused("Refusing to remove:\n- " . implode("\n- ", $plan['errors']));
        }
        $missing = [];
        foreach ($plan['steps'] as $s => $step) {
            foreach ($step['accept'] as $w) {
                if (! in_array($w['id'], $accepted, true)) {
                    $missing[] = "{$s}: --accept={$w['id']}";
                }
            }
        }
        if ($missing !== []) {
            throw new FeatureInstallRefused('The buyer has to accept these consequences explicitly: ' . implode(', ', $missing));
        }

        $statuses = new ModuleStatuses($this->statusesFile);
        $done = ['removed' => [], 'closed' => [], 'restart' => []];
        $registry = $this->registry();
        // a switch that a feature later in this plan carries too closes at that feature's step: a cascade that stops before it leaves it working
        $closesWith = [];
        foreach ($plan['order'] as $i => $slug) {
            $step = $plan['steps'][$slug];
            if ($step['switch_kept_for'] !== null) {
                continue;
            }
            $carrier = $slug;
            foreach (array_slice($plan['order'], $i + 1) as $later) {
                $lm = $registry->get($later) ?? [];
                if (($lm['app_switch'] ?? $later) === $step['app_switch'] || in_array($step['app_switch'], (array) ($lm['legacy_switches'] ?? []), true)) {
                    $carrier = $later;
                }
            }
            $closesWith[$carrier][] = $step['app_switch'];
        }
        foreach ($plan['order'] as $slug) {
            $step = $plan['steps'][$slug];
            $manifest = $registry->get($slug); // read before the module is switched off: a disabled module is no longer on the registry
            // closed first: if switching the module off fails, the feature is closed (404) but nothing is half-removed
            foreach (array_values(array_unique($closesWith[$slug] ?? [])) as $switch) {
                if (Schema::hasTable('app_features')
                    && DB::table('app_features')->where('slug', $switch)->update(['status' => 0, 'updated_at' => now()]) > 0) {
                    $done['closed'][] = $switch;
                }
                // a write straight to the table skips the model's hook: the remembered "open" would keep answering
                \App\Services\AppFeatureService::forgetStatus((string) $switch);
            }
            $statuses->disable($step['module']);
            FeatureAssets::unpublish(
                $this->modulesPath . '/' . $step['module'],
                array_map(fn ($m) => $this->modulesPath . '/' . $m, array_keys(array_filter($statuses->all()))),
            );
            // its notifications go with it (the rows and the keys of their texts, in one transaction)
            NotificationTemplates::removeFeature($slug);
            // nothing of an uninstalled feature appears in the panel: its menu rows go with it. A feature later in a cascade still counts as staying
            // until its own step, so a cascade that stops half-way never leaves an installed feature without its page or permission
            if ($manifest !== null) {
                $staying = array_values(array_filter($registry->all(), fn ($m, $k) => $k !== $slug && ! in_array($k, $done['removed'], true), ARRAY_FILTER_USE_BOTH));
                (new PanelSlotsApplier())->remove($manifest, $slug, $staying);
            }
            PanelMenuGate::forget();
            $done['removed'][] = $slug;
            if ($step['queues'] !== []) {
                $done['restart'][$slug] = $step['queues'];
            }
        }

        // its app texts leave the language bundle with it (a deliberate removal, so the "more than a fifth" guard does not apply)
        \App\Support\I18n\TranslationImporter::forApp($this->modulesPath, $this->statusesFile)->importOwnedAppAssets(false, refresh: true, force: true);
        \App\Support\I18n\TranslationStats::recompute();

        $registry = $this->registry();
        $registry->isCached() ? $registry->cache() : $registry->refresh();

        return $done;
    }

    // ------------------------------------------------------------------ internals

    /** @return list<array{code:string,path:string,message:string}> */
    private function violations(string $moduleDir): array
    {
        $dir = $this->modulesPath . '/' . $moduleDir;
        $m = json_decode((string) @file_get_contents($dir . '/feature.json'), true);

        return is_array($m) ? (new FeatureValidator($dir, null, false))->validate($m) : [['code' => 'unreadable', 'path' => '', 'message' => 'feature.json cannot be read']];
    }

    private function registry(): FeatureRegistry
    {
        return new FeatureRegistry($this->modulesPath, $this->statusesFile, $this->cacheFile);
    }

    private function resolve(FeatureRegistry $registry, string $wanted): ?string
    {
        if ($registry->has($wanted)) {
            return $wanted;
        }
        foreach ($registry->all() as $slug => $m) {
            if (($m['module'] ?? null) === $wanted) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * What stays after the removal: the feature's own tables (with the server's own row estimate, never a scan)
     * and the columns / indexes it added to base tables. Nothing here is ever dropped.
     *
     * @return array{tables:array<int,array{name:string,rows:int|null}>,alters:string[]}
     */
    private function dataFate(array $m): array
    {
        $tables = [];
        foreach ((array) ($m['slots']['data']['tables'] ?? []) as $t) {
            if (! is_string($t)) {
                continue;
            }
            $rows = null;
            if (Schema::hasTable($t)) {
                $row = DB::selectOne('SELECT TABLE_ROWS AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]);
                $rows = $row !== null ? (int) $row->n : null;
            }
            $tables[] = ['name' => $t, 'rows' => $rows];
        }
        $alters = [];
        foreach ((array) ($m['slots']['data']['alters'] ?? []) as $a) {
            if (is_array($a) && is_string($a['table'] ?? null)) {
                $alters[] = $a['table'] . ' (' . (string) ($a['kind'] ?? 'change') . ')';
            }
        }

        return ['tables' => $tables, 'alters' => $alters];
    }

    /** @return int|null null = this queue driver cannot count */
    private function pendingJobs(string $queue): ?int
    {
        if (config('queue.default') !== 'database') {
            return null;
        }
        $table = (string) config('queue.connections.database.table', 'jobs');
        if (! Schema::hasTable($table)) {
            return null;
        }

        return (int) DB::table($table)->where('queue', $queue)->count();
    }
}
