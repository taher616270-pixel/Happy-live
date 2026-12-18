<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Compare (and optionally fix) the admin sidebar's order and nesting against
 * resources/admin/menu-order.manifest — which is GENERATED from
 * AdminMenuRebuildSeeder::tree() by `php artisan appgo:menu-manifest --write`,
 * the single source of truth for the sidebar. (It used to be hand-edited and drifted
 * from both tree() and deploy/admin-menu.manifest.)
 *
 * The existing admin-menu.manifest guard only asserts that the rows exist.
 * An install could have all of them and still show a different sidebar: items sat at a
 * different position and a feature's menu entry could drift to the end of the
 * list. An install built from an old database dump keeps the old order, and
 * deploys only ever sync code.
 *
 * Rows are matched by (parent title, title, uri), never by id: ids are assigned
 * per-install and differ everywhere. A row the owner arranged in Menu Order (admin_menu.arranged) is his: it is never reported as drift and
 * --apply never moves it.
 */
class SyncAdminMenuOrder extends Command
{
    protected $signature = 'appgo:sync-menu-order
        {--apply : Write the reference order and nesting instead of only reporting}
        {--manifest= : Path to the reference manifest (defaults to the shipped one)}';

    protected $description = 'Report — or with --apply, fix — admin sidebar order drift against the shipped menu-order manifest';

    public function handle(): int
    {
        $this->planted = null;

        $path = $this->option('manifest') ?: resource_path('admin/menu-order.manifest');
        if (!is_readable($path)) {
            $this->line('  <comment>no menu-order manifest shipped — skipping</comment>');
            return 0;
        }

        $reference = $this->readManifest($path);
        if (empty($reference)) {
            $this->error('  menu-order manifest is empty or malformed');
            return 1;
        }

        $live = $this->readLive();

        $missing = [];
        $drift = [];
        $moved = [];

        foreach ($reference as $key => $want) {
            $have = $live[$key] ?? $this->findMoved($live, $want);
            if (!$have) {
                $missing[$key] = $want;
                continue;
            }

            if (! empty($have['arranged'])) {
                continue; // the owner placed this row in Menu Order: his order is the reference
            }

            if ($have['parent'] !== $want['parent']) {
                $moved[$key] = ['want' => $want, 'have' => $have];
            } elseif ((int) $have['order'] !== (int) $want['order']) {
                $drift[$key] = ['want' => $want, 'have' => $have];
            }
        }

        $matched = array_map(
            fn ($row) => $row['id'],
            array_filter(array_map(
                fn ($want) => $live[$this->key($want['parent'], $want['title'], $want['uri'])]
                    ?? $this->findMoved($live, $want),
                $reference
            ))
        );
        // rows a feature planted itself (feature_panel_rows) are expected, not drift: the reference only knows the base
        // (by id AND uri/title: seeders rebuild admin_menu and hand ids out again)
        $extra = array_filter($live, fn ($row) => !in_array($row['id'], $matched, true) && !$this->isPlanted($row) && empty($row['arranged']));

        // the rule: the settings page is the last item of its section (also for the pages a feature planted)
        $settingsPlan = \App\Features\PanelSettingsLast::plan();

        if (empty($drift) && empty($moved) && empty($missing) && empty($extra) && empty($settingsPlan)) {
            $this->line(sprintf('  <info>✓ sidebar order matches the reference (%d items), every section ends with its settings</info>', count($reference)));
            return 0;
        }

        $this->report($drift, $moved, $missing, $extra);
        if (!empty($settingsPlan)) {
            $this->line('  <fg=red>✖ ' . count($settingsPlan) . ' item(s) in a section whose settings page is not the last:</>');
            $this->emit($settingsPlan, 12, count($settingsPlan), fn ($row) => sprintf('%s (under %s)', $row['title'], $row['section']));
        }

        if (!$this->option('apply')) {
            $this->line('  <comment>Run with --apply to fix the order to the reference.</comment>');
            return 2;
        }

        $code = $this->apply($reference);
        $count = \App\Features\PanelSettingsLast::apply();
        $this->line(sprintf('  <info>✓ %d item(s) moved so every section ends with its settings</info>', $count));

        return $code;
    }

    /**
     * @return array<string, array{order:int, parent:string, title:string, uri:string}>
     */
    private function readManifest(string $path): array
    {
        $out = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = explode("\t", $line);
            if (count($parts) < 4) {
                continue;
            }
            [$order, $parent, $title, $uri] = $parts;
            $out[$this->key($parent, $title, $uri)] = [
                'order' => (int) $order,
                'parent' => $parent,
                'title' => $title,
                'uri' => $uri,
            ];
        }

        return $out;
    }

    /** @var array<int,string>|null admin_menu id => ref_key of the rows a feature planted itself */
    private ?array $planted = null;

    /** @return array<int,string> */
    private function planted(): array
    {
        return $this->planted ??= \App\Support\SchemaProbe::hasTable('feature_panel_rows')
            ? DB::table('feature_panel_rows')->where('kind', 'menu')->whereNotNull('ref_id')->pluck('ref_key', 'ref_id')->all()
            : [];
    }

    /** by id AND uri/title: seeders rebuild admin_menu and hand ids out again */
    private function isPlanted(array $row): bool
    {
        $key = $this->planted()[$row['id']] ?? null;

        return $key !== null && ($key === 'section:' . $row['title'] || ltrim($row['uri'], '/') === $key);
    }

    /**
     * A planted row takes a slot in its parent and shifts the base rows after it by one (PanelSlotsApplier). The
     * reference only knows the base, so a base row's position is its stored order minus the planted siblings before it.
     *
     * @param array<int,int> $plantedOrders stored orders of the planted rows under one parent
     */
    private function basePosition(int $stored, array $plantedOrders): int
    {
        return $stored - count(array_filter($plantedOrders, fn ($o) => $o < $stored));
    }

    /** the stored order that puts a base row at $position given the planted rows under its parent */
    private function storedOrder(int $position, array $plantedOrders): int
    {
        sort($plantedOrders);
        $stored = $position;
        foreach ($plantedOrders as $o) {
            if ($o <= $stored) {
                $stored++;
            }
        }

        return $stored;
    }

    /** @return array<int,array<int,int>> parent_id => stored orders of the planted rows under it */
    private function plantedOrdersByParent(): array
    {
        $out = [];
        foreach (DB::table('admin_menu')->get(['id', 'parent_id', 'order', 'title', 'uri']) as $row) {
            if ($this->isPlanted(['id' => (int) $row->id, 'title' => (string) $row->title, 'uri' => (string) $row->uri])) {
                $out[(int) $row->parent_id][] = (int) $row->order;
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{id:int, order:int, parent:string, title:string, uri:string}>
     */
    private function readLive(): array
    {
        $rows = DB::table('admin_menu')->get(['id', 'parent_id', 'order', 'title', 'uri'] + (\App\Support\SchemaProbe::hasColumn('admin_menu', 'arranged') ? [5 => 'arranged'] : []) + (\App\Support\MenuNewDot::enabled() ? [6 => 'is_new'] : []));
        $titleById = $rows->pluck('title', 'id');
        $plantedOrders = $this->plantedOrdersByParent();

        $out = [];
        foreach ($rows as $row) {
            $parent = $row->parent_id ? (string) ($titleById[$row->parent_id] ?? '') : '';
            $item = [
                'id' => (int) $row->id,
                'order' => (int) $row->order,
                'parent' => $parent,
                'title' => (string) $row->title,
                'uri' => (string) $row->uri,
                // a row planted after the menu existed stays at the end of its level until the owner has seen it
                'arranged' => ! empty($row->arranged ?? 0) || ! empty($row->is_new ?? 0),
            ];
            if (! $this->isPlanted($item)) {
                $item['order'] = $this->basePosition($item['order'], $plantedOrders[(int) $row->parent_id] ?? []);
            }
            $out[$this->key($parent, $row->title, (string) $row->uri)] = $item;
        }

        return $out;
    }

    private function key(string $parent, string $title, string $uri): string
    {
        return trim($parent) . '|' . trim($title) . '|' . trim($uri);
    }

    /**
     * The same item sitting under a different section. Matched on uri, which is
     * unique per page; sections carry no uri, so a section that was renamed is
     * reported as missing rather than guessed at.
     */
    private function findMoved(array $live, array $want): ?array
    {
        if (trim($want['uri']) === '') {
            return null;
        }

        foreach ($live as $row) {
            if (trim($row['uri']) === trim($want['uri']) && $row['title'] === $want['title']) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Every count here is split into root sections vs pages, and every list
     * that gets cut says so on the line where it is cut.
     *
     * This block used to print the first 12 drifted rows and stop silently. In
     * one run the 123 drifted rows were 19 root sections + 104 pages, but
     * the 12 that fit were all pages — so the report read as "no section moved"
     * and the operator diagnosed a bug that did not exist (concluding --apply
     * could not write root order) while the real one, an unscoped `order + 1`
     * in the seeder, went unlooked-at. A truncating message that does not admit
     * it is truncating misleads the person reading it.
     */
    private function report(array $drift, array $moved, array $missing, array $extra): void
    {
        if (!empty($moved)) {
            $this->line('  <fg=red>✖ ' . $this->tally($moved, 'item(s) under the wrong section', 'want') . ':</>');
            $this->emit($moved, 8, count($moved), fn ($row) => sprintf(
                '%s - reference under "%s", found under "%s"',
                $row['want']['title'],
                $row['want']['parent'] ?: '(root)',
                $row['have']['parent'] ?: '(root)'
            ));
        }

        if (!empty($drift)) {
            $this->line('  <fg=red>✖ ' . $this->tally($drift, 'item(s) in the wrong place', 'want') . ':</>');
            // Root sections first: they are the whole-sidebar moves, and they
            // are exactly what got buried under the page rows last time.
            uasort($drift, fn ($a, $b) => ($a['want']['parent'] === '' ? 0 : 1) <=> ($b['want']['parent'] === '' ? 0 : 1));
            $this->emit($drift, 12, count($drift), fn ($row) => sprintf(
                '%s%s - reference %d, found %d',
                $row['want']['title'],
                $row['want']['parent'] !== '' ? " (under {$row['want']['parent']})" : ' (top-level section)',
                $row['want']['order'],
                $row['have']['order']
            ));
        }

        foreach (['missing from this server' => $missing, 'extra to the reference' => $extra] as $label => $set) {
            if (!empty($set)) {
                $this->line('  <comment>' . $this->tally($set, $label, null) . ':</comment>');
                $this->emit($set, 6, count($set), fn ($row) => $row['title']
                    . ($row['parent'] !== '' ? " (under {$row['parent']})" : ' (top-level section)'));
            }
        }
    }

    /**
     * "123 item(s) in the wrong place (19 top-level sections + 104 pages)"
     */
    private function tally(array $set, string $label, ?string $key): string
    {
        $roots = 0;
        foreach ($set as $row) {
            $parent = $key !== null ? $row[$key]['parent'] : $row['parent'];
            if ($parent === '') {
                $roots++;
            }
        }

        return sprintf('%d %s (%d top-level sections + %d pages)', count($set), $label, $roots, count($set) - $roots);
    }

    private function emit(array $set, int $limit, int $total, callable $format): void
    {
        $shown = 0;
        foreach ($set as $row) {
            if ($shown++ >= $limit) {
                break;
            }
            $this->line('     ' . $format($row));
        }

        if ($total > $limit) {
            $this->line(sprintf(
                '     <comment>... showing %d of %d - the other %d are cut from the display only, and counted in the number above.</comment>',
                $limit,
                $total,
                $total - $limit
            ));
        }
    }

    /**
     * Only `order` and `parent_id` are written — titles, uris, icons and
     * permissions belong to the install and are never touched here.
     */
    private function apply(array $reference): int
    {
        $live = $this->readLive();
        // Parents are resolved among ROOT rows only. A plain pluck('id','title')
        // over the whole table collapses the 8 titles that exist both as a
        // section and as a page inside it (Users, Settings, Reports ...)
        // onto the PAGE's id — it is
        // always inserted after its section, so it wins the key. Any row that
        // genuinely needed re-parenting into one of those sections would have
        // been nested under a leaf page instead, and the check could never see
        // it because it compares parents by TITLE, which stays identical.
        $idByTitle = DB::table('admin_menu')->where('parent_id', 0)->pluck('id', 'title');
        $changed = 0;
        $plantedOrders = $this->plantedOrdersByParent();

        DB::transaction(function () use ($reference, $live, $idByTitle, $plantedOrders, &$changed) {
            foreach ($reference as $key => $want) {
                $have = $live[$key] ?? $this->findMoved($live, $want);
                if (!$have || !empty($have['arranged'])) {
                    continue;
                }

                $wantParentId = $want['parent'] === '' ? 0 : (int) ($idByTitle[$want['parent']] ?? 0);
                $update = [];
                if ((int) $have['order'] !== $want['order']) {
                    $update['order'] = $this->storedOrder($want['order'], $plantedOrders[$wantParentId] ?? []);
                }

                if ($want['parent'] !== '' && $wantParentId === 0) {
                    // Parent section absent here — leave nesting alone rather
                    // than orphaning the row under the root.
                    $wantParentId = null;
                }
                if ($wantParentId !== null) {
                    $haveParentId = $have['parent'] === ''
                        ? 0
                        : (int) ($idByTitle[$have['parent']] ?? 0);
                    if ($haveParentId !== $wantParentId) {
                        $update['parent_id'] = $wantParentId;
                    }
                }

                if (!empty($update)) {
                    DB::table('admin_menu')->where('id', $have['id'])->update($update);
                    $changed++;
                }
            }
        });

        $this->line(sprintf('  <info>✓ fixed %d item(s) to the reference order</info>', $changed));

        return 0;
    }
}
