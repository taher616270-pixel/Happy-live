<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureInstallRefused;
use App\Features\FeatureInstaller;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * What permissions this server has, whose they are, and what a feature added or removed.
 *
 * Owner = the feature that planted the permission (feature_panel_rows, kind permission), or `base` when no feature recorded it.
 * A permission a feature still declares in its feature.json but the base seeder plants (legacy) is `base` here, and `declared_by`
 * names the feature. A feature that was removed keeps its rows (nothing is ever deleted), so they are inert: listed only with
 * --all, as `removed`. The types are what the role editor offers it under; the roles are the panel roles it is granted to.
 *
 *   php artisan permissions:report                  # base, then each installed feature
 *   php artisan permissions:report --json > before.json
 *   (install a feature)
 *   php artisan permissions:report --diff=before.json   # what was added, removed, or changed owner
 */
class PermissionsReport extends Command
{
    protected $signature = 'permissions:report
        {--json : machine-readable output}
        {--all : also list the rows of features that were removed (kept, inert)}
        {--diff= : a JSON file written by an earlier --json run: print what was added, removed or moved since}';

    protected $description = 'List the panel permissions by owner (base or the feature that planted them) with their types and roles; --diff shows what changed since an earlier report';

    public function handle(): int
    {
        $installer = app(FeatureInstaller::class, [
            'modulesPath' => base_path('Modules'),
            'statusesFile' => (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')),
        ]);
        try {
            $installed = array_keys($installer->installed());
        } catch (FeatureInstallRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $rows = $this->collect($installed, (bool) $this->option('all'));

        $diffFile = $this->option('diff');
        if (is_string($diffFile) && $diffFile !== '') {
            return $this->diff($diffFile, $rows);
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(['version' => 1, 'counts' => $this->counts($rows), 'permissions' => $rows], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->text($rows);

        return self::SUCCESS;
    }

    /**
     * @param list<string> $installed slugs of the features that are on
     * @return list<array{slug:string,name:string,category:?string,owner:string,declared_by:?string,state:string,types:list<string>,roles:list<string>}>
     */
    private function collect(array $installed, bool $includeRemoved): array
    {
        $owners = DB::table('feature_panel_rows')->where('kind', 'permission')->pluck('feature_slug', 'ref_key')->all();
        $declared = $this->declaredByManifests();

        $types = [];
        foreach (DB::table('permission_types')->get(['permission_id', 'type']) as $t) {
            $types[(int) $t->permission_id][(string) $t->type] = true;
        }
        $roles = [];
        $grants = DB::table('admin_role_permissions as rp')->join('admin_roles as r', 'r.id', '=', 'rp.role_id')->get(['rp.permission_id', 'r.slug']);
        foreach ($grants as $g) {
            $roles[(int) $g->permission_id][(string) $g->slug] = true;
        }

        $out = [];
        foreach (DB::table('admin_permissions')->orderBy('slug')->get(['id', 'slug', 'name', 'category']) as $p) {
            $owner = (string) ($owners[$p->slug] ?? 'base');
            $state = $owner === 'base' || in_array($owner, $installed, true) ? 'active' : 'removed';
            if ($state === 'removed' && ! $includeRemoved) {
                continue;
            }
            $t = array_keys($types[(int) $p->id] ?? []);
            $r = array_keys($roles[(int) $p->id] ?? []);
            sort($t);
            sort($r);
            $out[] = [
                'slug' => (string) $p->slug,
                'name' => (string) $p->name,
                'category' => $p->category === null ? null : (string) $p->category,
                'owner' => $owner,
                'declared_by' => $owner === 'base' ? ($declared[$p->slug] ?? null) : null,
                'state' => $state,
                'types' => $t,
                'roles' => $r,
            ];
        }

        return $out;
    }

    /** @return array<string,string> permission slug => feature slug, from the feature.json files on disk */
    private function declaredByManifests(): array
    {
        $out = [];
        foreach (glob(base_path('Modules') . '/*/feature.json') ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (! is_array($m) || ! is_string($m['slug'] ?? null)) {
                continue;
            }
            foreach ((array) ($m['slots']['panel_permissions'] ?? []) as $p) {
                if (is_array($p) && is_string($p['key'] ?? null)) {
                    $out[$p['key']] = $m['slug'];
                }
            }
        }

        return $out;
    }

    /** @return array<string,int> owner => how many */
    private function counts(array $rows): array
    {
        $c = [];
        foreach ($rows as $r) {
            $c[$r['owner']] = ($c[$r['owner']] ?? 0) + 1;
        }
        ksort($c);

        return $c;
    }

    private function text(array $rows): void
    {
        $by = [];
        foreach ($rows as $r) {
            $by[$r['owner']][] = $r;
        }
        uksort($by, fn ($a, $b) => [$a !== 'base', $a] <=> [$b !== 'base', $b]);

        foreach ($by as $owner => $list) {
            $removed = $list[0]['state'] === 'removed' ? '  (feature removed: rows kept, inert)' : '';
            $this->line('');
            $this->info(sprintf('== %s (%d)%s ==', $owner, count($list), $removed));
            foreach ($list as $r) {
                $this->line(sprintf(
                    '%s | %s | types: %s | roles: %s%s',
                    $r['slug'],
                    $r['name'],
                    $r['types'] === [] ? '-' : implode(',', $r['types']),
                    $r['roles'] === [] ? '-' : implode(',', $r['roles']),
                    $r['declared_by'] !== null ? " | declared by feature {$r['declared_by']} (still planted by the base seeder)" : '',
                ));
            }
        }
        $this->line('');
        $this->info(sprintf('%d permission(s): %s', count($rows), implode(', ', array_map(fn ($o, $n) => "{$o} {$n}", array_keys($this->counts($rows)), $this->counts($rows)))));
    }

    private function diff(string $file, array $now): int
    {
        $old = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($old) || ! is_array($old['permissions'] ?? null)) {
            $this->error("{$file} is not a report written by permissions:report --json.");

            return self::FAILURE;
        }

        $before = [];
        foreach ($old['permissions'] as $r) {
            $before[(string) ($r['slug'] ?? '')] = $r;
        }
        $after = [];
        foreach ($now as $r) {
            $after[$r['slug']] = $r;
        }

        $added = [];
        $removed = [];
        $moved = [];
        foreach ($after as $slug => $r) {
            if (! isset($before[$slug])) {
                $added[] = ['slug' => $slug, 'owner' => $r['owner']];
            } elseif (($before[$slug]['owner'] ?? null) !== $r['owner']) {
                $moved[] = ['slug' => $slug, 'from' => $before[$slug]['owner'] ?? null, 'to' => $r['owner']];
            }
        }
        foreach ($before as $slug => $r) {
            if (! isset($after[$slug])) {
                $removed[] = ['slug' => $slug, 'owner' => $r['owner'] ?? null];
            }
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(['added' => $added, 'removed' => $removed, 'moved' => $moved], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        foreach ($added as $r) {
            $this->line("+ {$r['slug']}  ({$r['owner']})");
        }
        foreach ($removed as $r) {
            $this->line("- {$r['slug']}  ({$r['owner']})");
        }
        foreach ($moved as $r) {
            $this->line("~ {$r['slug']}  {$r['from']} -> {$r['to']}");
        }
        $this->info(sprintf('%d added, %d removed, %d changed owner.', count($added), count($removed), count($moved)));

        return self::SUCCESS;
    }
}
