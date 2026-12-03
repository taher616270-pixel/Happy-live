<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Admin\Support\PanelFragmentCache;
use App\Features\MenuRefs;
use App\Features\PanelMenuGate;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Report (and with --apply remove) the admin_menu rows whose uri leads nowhere: no admin route serves it, open or closed.
 *
 * Old installs keep rows the base planted before a screen moved to a feature (tickets, customer-service, room-backgrounds): the
 * sidebar draws them and the click is a 404, and feature:upgrade leaves them as they are.
 *
 * A row is DEAD only when its uri matches no route of the admin router NOW and is not declared by the code of any module that is
 * switched off either (its feature.json panel_screens for the admin portal, or an admin route file of it). A row of a closed
 * feature is the gate's to hide (PanelMenuGate), not this command's to delete. Rows with an external url are never touched.
 */
class PanelMenuAudit extends Command
{
    protected $signature = 'panel:menu-audit
        {--apply : Back the table up, delete the dead rows and the sections they leave empty, then feature:clear}
        {--restore= : Put back the rows and role links of a backup file written by --apply (rows that are missing only; nothing is overwritten or deleted)}
        {--modules-path= : Modules folder (default: the configured one)}
        {--statuses-file= : modules_statuses.json (default: the configured one)}
        {--backup-dir= : Where the backup goes (default: storage/app/menu-backups)}';

    protected $description = 'Report (or with --apply remove) admin_menu rows whose uri reaches no admin route, open or closed';

    /** pages every working panel has: if the router says one of them leads nowhere, the router is not what we think it is */
    private const KNOWN_WORKING = ['auth/menu'];

    /** a clean-up that wants to remove more than this is a broken audit, not a clean-up */
    private const MAX_DEAD = 30;
    private const MAX_DEAD_SHARE = 0.20;

    public function handle(): int
    {
        if (is_string($this->option('restore')) && $this->option('restore') !== '') {
            return $this->restore((string) $this->option('restore'));
        }

        if (! Schema::hasTable('admin_menu')) {
            $this->error('no admin_menu table');

            return self::FAILURE;
        }

        $rows = DB::table('admin_menu')->orderBy('id')->get(['id', 'parent_id', 'order', 'title', 'uri'])->keyBy('id');
        $closed = $this->closedModulesDeclared();
        $recorded = $this->recordedByFeatures();

        $dead = [];
        foreach ($rows as $row) {
            $uri = $this->path((string) $row->uri);
            if ($uri === null || $this->reaches($uri) || $this->declaredByClosedModule($uri, $closed)
                || isset($recorded['ids'][(int) $row->id]) || isset($recorded['uris'][$uri])) {
                continue;
            }
            $dead[(int) $row->id] = $row;
        }

        $emptied = $this->emptiedSections($rows, array_keys($dead));

        $this->report($rows, $dead, $emptied);
        $this->reportStaleRefs();

        if (! $this->option('apply') || ($dead === [] && $emptied === [])) {
            if (! $this->option('apply') && ($dead !== [] || $emptied !== [])) {
                $this->line('  dry run: nothing changed. Run with --apply to back up and delete.');
            }

            return self::SUCCESS;
        }

        if ($why = $this->refuseReason($rows, $dead)) {
            $this->error('  REFUSED, nothing deleted: ' . $why);

            return self::FAILURE;
        }

        $ids = array_values(array_unique([...array_keys($dead), ...$emptied]));
        $file = $this->backup();
        if ($file === null) {
            $this->error('  backup could not be written: nothing deleted');

            return self::FAILURE;
        }
        $this->line('  backup: ' . $file);

        DB::transaction(function () use ($ids): void {
            $pivot = (string) config('admin.database.role_menu_table', 'admin_role_menu');
            if (Schema::hasTable($pivot)) {
                DB::table($pivot)->whereIn('menu_id', $ids)->delete();
            }
            DB::table('admin_menu')->whereIn('id', $ids)->delete();
        });
        PanelFragmentCache::bump();
        PanelMenuGate::forget();
        $this->call('feature:clear');
        $this->info('  deleted ' . count($ids) . ' row(s)');

        return self::SUCCESS;
    }

    /** why --apply must not run on this audit (a broken router would make every row look dead), or null when it may */
    private function refuseReason($rows, array $dead): ?string
    {
        foreach (self::KNOWN_WORKING as $probe) {
            if (! $this->reaches($probe)) {
                return "the admin router does not serve '{$probe}', so its routes are not loaded and every row would look dead";
            }
        }
        foreach ($dead as $r) {
            if (in_array($this->path((string) $r->uri), self::KNOWN_WORKING, true)) {
                return "the row '{$r->title}' ({$r->uri}) is a page every panel has and it came out dead";
            }
        }
        $withUri = $rows->filter(fn ($r) => $this->path((string) $r->uri) !== null)->count();
        if (count($dead) > self::MAX_DEAD || ($withUri > 0 && count($dead) / $withUri > self::MAX_DEAD_SHARE)) {
            return sprintf('%d of %d pages came out dead (limit %d rows and %d%%): look at the report, this is not a normal clean-up', count($dead), $withUri, self::MAX_DEAD, (int) (self::MAX_DEAD_SHARE * 100));
        }

        return null;
    }

    /** @return array{ids:array<int,true>,uris:array<string,true>} what a feature recorded as its menu row (feature_panel_rows): never this command's to delete */
    private function recordedByFeatures(): array
    {
        $out = ['ids' => [], 'uris' => []];
        if (! Schema::hasTable('feature_panel_rows')) {
            return $out;
        }
        foreach (DB::table('feature_panel_rows')->where('kind', 'menu')->get(['ref_key', 'ref_id']) as $r) {
            if ($r->ref_id !== null) {
                $out['ids'][(int) $r->ref_id] = true;
            }
            if (! str_starts_with((string) $r->ref_key, 'section:')) {
                $out['uris'][trim((string) preg_replace('/[?#].*$/s', '', (string) $r->ref_key), '/')] = true;
            }
        }

        return $out;
    }

    private function restore(string $file): int
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data) || ! is_array($data['admin_menu'] ?? null) || ! is_array($data['role_menu'] ?? null)) {
            $this->error('  not a menu backup: ' . $file);

            return self::FAILURE;
        }
        $pivot = (string) config('admin.database.role_menu_table', 'admin_role_menu');
        $rows = $links = 0;
        DB::transaction(function () use ($data, $pivot, &$rows, &$links): void {
            foreach ($data['admin_menu'] as $row) {
                if (is_array($row) && isset($row['id']) && ! DB::table('admin_menu')->where('id', $row['id'])->exists()) {
                    DB::table('admin_menu')->insert($row);
                    $rows++;
                }
            }
            if (Schema::hasTable($pivot)) {
                foreach ($data['role_menu'] as $link) {
                    if (is_array($link) && isset($link['menu_id'], $link['role_id'])
                        && DB::table('admin_menu')->where('id', $link['menu_id'])->exists()
                        && ! DB::table($pivot)->where(['menu_id' => $link['menu_id'], 'role_id' => $link['role_id']])->exists()) {
                        DB::table($pivot)->insert($link);
                        $links++;
                    }
                }
            }
        });
        PanelFragmentCache::bump();
        PanelMenuGate::forget();
        $this->call('feature:clear');
        $this->info("  restored {$rows} row(s) and {$links} role link(s) from {$file}");

        return self::SUCCESS;
    }
    /** the path the row opens inside the admin panel, or null when the row is not an internal page (a section, an external url) */
    private function path(string $uri): ?string
    {
        $uri = trim($uri);
        if ($uri === '' || $uri === '#' || str_contains($uri, '://') || str_starts_with($uri, '//') || preg_match('/^[a-z][a-z0-9+.\-]*:/i', $uri) === 1) {
            return null;
        }
        $uri = preg_replace('/[?#].*$/s', '', $uri) ?? $uri;
        $uri = trim($uri, '/');

        return $uri === '' ? null : $uri;
    }

    /** does the admin router serve this path now (any verb: a POST-only route is not a 404) */
    private function reaches(string $uri): bool
    {
        $prefix = trim((string) config('admin.route.prefix'), '/');
        $request = Request::create('/' . ($prefix === '' ? '' : $prefix . '/') . $uri, 'GET');
        try {
            $route = app('router')->getRoutes()->match($request);

            return ! $route->isFallback;
        } catch (MethodNotAllowedHttpException) {
            return true;
        } catch (NotFoundHttpException) {
            return false;
        }
    }

    /** @return string[] every path an admin route of a module that is switched off declares */
    private function closedModulesDeclared(): array
    {
        $modules = (string) ($this->option('modules-path') ?: config('modules.paths.modules', base_path('Modules')));
        $statusFile = (string) ($this->option('statuses-file') ?: config('modules.activators.file.statuses-file', base_path('modules_statuses.json')));
        $raw = is_file($statusFile) ? json_decode((string) file_get_contents($statusFile), true) : [];
        $status = is_array($raw) ? $raw : [];

        $paths = [];
        foreach (glob($modules . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (($status[basename($dir)] ?? false) === true) {
                continue;
            }
            $manifest = is_file($dir . '/feature.json') ? json_decode((string) file_get_contents($dir . '/feature.json'), true) : null;
            foreach ((array) (($manifest['slots'] ?? [])['panel_menu'] ?? []) as $section) {
                foreach ([$section, ...(array) ($section['children'] ?? [])] as $item) {
                    if (is_array($item) && is_string($item['uri'] ?? null)) {
                        $paths[] = trim((string) preg_replace('/[?#].*$/s', '', $item['uri']), '/');
                    }
                }
            }
            foreach ((array) (($manifest['slots'] ?? [])['panel_screens'] ?? []) as $screen) {
                if (is_string($screen['path'] ?? null)) {
                    $paths[] = trim($screen['path'], '/');
                }
                foreach ((array) (($screen['portals'] ?? [])['admin'] ?? []) as $entry) {
                    $uri = is_array($entry) ? ($entry[1] ?? null) : null;
                    if (is_string($uri)) {
                        $paths[] = trim($uri, '/');
                    }
                }
            }
            foreach (glob($dir . '/Routes/*.php') ?: [] as $file) {
                $code = (string) file_get_contents($file);
                // only the route files that speak of the admin panel; an api.php that happens to name a word is not an admin page
                if (! preg_match('/admin\.route\.prefix|[\'"\/]admin[\'"\/]/', $code)) {
                    continue;
                }
                if (preg_match_all('/[\'"]([A-Za-z0-9_\-\/{}.]+)[\'"]/', $code, $m)) {
                    foreach ($m[1] as $lit) {
                        $paths[] = trim($lit, '/');
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($paths, fn (string $p): bool => $p !== '')));
    }

    /** @param string[] $declared */
    private function declaredByClosedModule(string $uri, array $declared): bool
    {
        foreach ($declared as $p) {
            if ($p === $uri || str_starts_with($p, $uri . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param \Illuminate\Support\Collection $rows
     * @param int[] $deadIds
     * @return int[] sections that had children and keep none once the dead rows are gone
     */
    private function emptiedSections($rows, array $deadIds): array
    {
        $children = [];
        foreach ($rows as $r) {
            $children[(int) $r->parent_id][] = (int) $r->id;
        }
        $dead = array_flip($deadIds);
        $emptied = [];
        $remains = function (int $id) use (&$remains, $children, $dead, &$emptied): bool {
            if (isset($dead[$id])) {
                return false;
            }
            $kids = $children[$id] ?? [];
            if ($kids === []) {
                return true;
            }
            $any = false;
            foreach ($kids as $k) {
                $any = $remains($k) || $any;
            }
            if (! $any) {
                $emptied[] = $id;
            }

            return $any;
        };
        foreach ($children[0] ?? [] as $top) {
            $remains($top);
        }

        return $emptied;
    }

    private function report($rows, array $dead, array $emptied): void
    {
        $this->line('  admin_menu rows: ' . $rows->count());
        $this->line('  dead rows (uri reaches no admin route, open or closed): ' . count($dead));
        foreach ($dead as $r) {
            $parent = (int) $r->parent_id === 0 ? '(top)' : ($rows[(int) $r->parent_id]->title ?? '?') . ' #' . $r->parent_id;
            $this->line(sprintf('    id=%d  title=%s  uri=%s  parent=%s', $r->id, $r->title, $r->uri, $parent));
        }
        $this->line('  sections left empty by removing them: ' . count($emptied));
        foreach ($emptied as $id) {
            $this->line(sprintf('    id=%d  title=%s', $id, $rows[$id]->title));
        }
    }

    /** a recorded menu row whose id is no longer the row of its page: the gate follows the uri, but the record is wrong until panel:menu-refs --apply */
    private function reportStaleRefs(): void
    {
        $stale = array_values(array_filter(MenuRefs::all(), fn (array $r): bool => $r['state'] !== MenuRefs::OK));
        $this->line('  recorded menu rows (feature_panel_rows) whose id is not the row of their page: ' . count($stale));
        foreach ($stale as $r) {
            $this->line(sprintf('    %s  %s  recorded id=%s  %s  rows now=%s', $r['feature_slug'], $r['ref_key'], $r['ref_id'] ?? 'null', $r['state'], implode(',', $r['ids']) ?: '-'));
        }
        if ($stale !== []) {
            $this->line('    run php artisan panel:menu-refs --apply to point the moved ones at their rows.');
        }
    }

    private function backup(): ?string
    {
        $dir = (string) ($this->option('backup-dir') ?: storage_path('app/menu-backups'));
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return null;
        }
        $pivot = (string) config('admin.database.role_menu_table', 'admin_role_menu');
        $payload = [
            'taken_at' => now()->toIso8601String(),
            'admin_menu' => DB::table('admin_menu')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'role_menu_table' => $pivot,
            'role_menu' => Schema::hasTable($pivot) ? DB::table($pivot)->get()->map(fn ($r) => (array) $r)->all() : [],
        ];
        $file = $dir . '/' . date('Ymd-His') . '.json';
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json !== false && file_put_contents($file, $json) !== false ? $file : null;
    }
}
