<?php

declare(strict_types=1);

namespace App\Features;

use App\Support\SchemaProbe;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * S4: which admin_menu rows are hidden because the feature that PLANTED them is switched off (its module is not enabled, or its switch in /admin/app-features is closed: FeatureSwitch).
 *
 * Only rows recorded in feature_panel_rows (kind menu) can ever be hidden, and only while the module of the feature
 * that recorded them is not enabled in modules_statuses.json or the feature is switched off. The record says WHICH row: the admin_menu.id AND the
 * uri (a section: its title). Seeders truncate and rebuild admin_menu and ids are handed out again, so a base row that
 * now sits on a recorded id is not the feature's unless its uri (title) is the recorded one too.
 *
 * Derived from the module state, so feature:remove has nothing to undo and enabling the module shows the rows
 * again; no row is deleted (role bindings and order survive).
 */
final class PanelMenuGate
{
    private static ?self $default = null;

    /** answer kept for a few seconds per process: the sidebar asks once per menu item */
    private const MEMO_SECONDS = 5;

    /** @var array{at:int,ids:array<int,string>}|null */
    private ?array $memo = null;

    /** @var array{at:int,uris:array<string,true>}|null the platform-only uris, kept like the answer above: the sidebar asks once per menu row, 70 times a page */
    private ?array $platformMemo = null;

    public function __construct(private readonly string $modulesPath, private readonly string $statusesFile)
    {
    }

    public static function default(): self
    {
        return self::$default ??= new self(base_path('Modules'), (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')));
    }

    /** test seam */
    public static function useDefault(?self $gate): void
    {
        self::$default = $gate;
    }

    /**
     * A menu entry its feature declared with `platform_only: true` (slots.panel_menu): the platform administrator sees it and nobody else, not by a role
     * binding and not by a permission (a page that only the '*' grant opens, as the coin price and the wallet freeze). The row is told by its uri, the
     * feature.json files are the truth, so a rebuilt menu keeps it. Same hash key as the enabled slugs: the files and their times.
     */
    public function isPlatformOnly(array $item): bool
    {
        $uri = $item['uri'] ?? null;
        if (! is_string($uri) || trim($uri) === '') {
            return false;
        }
        if ($this->platformMemo === null || time() - $this->platformMemo['at'] >= self::MEMO_SECONDS) {
            // the files and their times are the cache key: one glob and one stat per feature.json, once per MEMO_SECONDS (not once per menu row)
            $stamp = '';
            foreach (glob($this->modulesPath . '/*/feature.json') ?: [] as $f) {
                $stamp .= $f . filemtime($f);
            }
            $uris = Cache::remember('panel_menu_gate_platform:' . md5($stamp), 3600, fn () => $this->platformOnlyUris());
            $this->platformMemo = ['at' => time(), 'uris' => array_fill_keys($uris, true)];
        }

        return isset($this->platformMemo['uris'][ltrim($uri, '/')]);
    }

    /** @return list<string> */
    private function platformOnlyUris(): array
    {
        $out = [];
        $walk = function (array $nodes) use (&$walk, &$out): void {
            foreach ($nodes as $n) {
                if (! is_array($n)) {
                    continue;
                }
                if (! empty($n['children']) && is_array($n['children'])) {
                    $walk($n['children']);
                } elseif (($n['platform_only'] ?? false) === true && is_string($n['uri'] ?? null)) {
                    $out[] = ltrim($n['uri'], '/');
                }
            }
        };
        foreach (self::manifests($this->modulesPath) as $m) {
            $walk((array) (($m['slots'] ?? [])['panel_menu'] ?? []));
        }

        return array_values(array_unique($out));
    }

    public static function forget(): void
    {
        if (self::$default !== null) {
            self::$default->memo = null;
            self::$default->platformMemo = null;
        }
    }

    /** @param array<string,mixed> $item a menu item as laravel-admin hands it to the sidebar (it carries the row's id) */
    public function hides(array $item): bool
    {
        $id = $item['id'] ?? null;
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return false;
        }

        $hidden = $this->hiddenIds();
        $key = $hidden[(int) $id] ?? null;
        if ($key === null) {
            return false;
        }
        if (str_starts_with($key, 'section:')) {
            return ($item['title'] ?? null) === substr($key, 8) && trim((string) ($item['uri'] ?? '')) === '';
        }

        return is_string($item['uri'] ?? null) && ltrim($item['uri'], '/') === $key;
    }

    /** @return array<int,string> admin_menu id => the recorded uri (or section:<title>) of a row planted by a feature whose module is off */
    public function hiddenIds(): array
    {
        if ($this->memo !== null && time() - $this->memo['at'] < self::MEMO_SECONDS) {
            return $this->memo['ids'];
        }
        if (! SchemaProbe::hasTable('feature_panel_rows')) {
            return $this->remember([]);
        }
        $rows = DB::table('feature_panel_rows')->where('kind', 'menu')->whereNotNull('ref_id')->get(['feature_slug', 'ref_id', 'ref_key']);
        if ($rows->isEmpty()) {
            return $this->remember([]);
        }
        $raw = is_file($this->statusesFile) ? (string) file_get_contents($this->statusesFile) : '';
        $stamp = '';
        foreach (glob($this->modulesPath . '/*/feature.json') ?: [] as $f) {
            $stamp .= $f . filemtime($f);
        }
        // the enabled slugs depend on the switches and the feature.json files only: their hash is the cache key
        $enabled = Cache::remember('panel_menu_gate:' . md5($raw . '|' . $stamp), 3600, fn () => $this->enabledSlugs($raw));
        $ids = [];
        $open = [];
        $off = [];
        foreach (MenuRefs::resolve($rows->all()) as $rec) {
            $on = in_array($rec['feature_slug'], $enabled, true) && \App\Support\FeatureSwitch::isOn($rec['feature_slug']);
            // a feature whose module is off, or whose switch is closed in /admin/app-features (FeatureSwitch), has no rows in the sidebar
            if (! $on) {
                if ($rec['ref_id'] !== null) {
                    $ids[$rec['ref_id']] = $rec['ref_key'];
                }
                $off[] = $rec;
            } else {
                // the rows of a feature that is on are known by what they are NOW (their recorded id may be stale), the recorded id stays for what it was
                if ($rec['ref_id'] !== null) {
                    $open[$rec['ref_id']] = $rec['ref_key'];
                }
                foreach ($rec['ids'] as $id) {
                    $open[$id] = $rec['ref_key'];
                }
            }
        }
        $ids = $this->followTheMovedRows($ids, $off, $open);

        return $this->remember($this->keepSectionsThatHoldAnOpenRow($ids, $open));
    }

    /**
     * A recorded id that no longer is the row of the recorded page (a rebuild of admin_menu handed the ids out again, see MenuRefs) hides nothing, and the
     * page of the closed feature stays in the sidebar with a 404 behind it. The uri names the page: the ONE row that has the recorded uri is hidden too.
     * Nothing else is guessed: a uri that two rows have (ambiguous) and a section (a title is not a page: the base has sections of the same title) hide
     * nothing until panel:menu-refs settles the record, which is what the gate did before this. A uri that a row of a feature that is ON recorded as well
     * (two features record the same page) is not hidden.
     *
     * @param array<int,string> $ids hidden id => recorded key
     * @param list<array{feature_slug:string,ref_key:string,ref_id:?int,state:string,ids:list<int>}> $off the resolved records of the features that are off
     * @param array<int,string> $open id => recorded key of the rows recorded by a feature that is on
     * @return array<int,string>
     */
    private function followTheMovedRows(array $ids, array $off, array $open): array
    {
        $openKeys = array_flip(array_values($open));
        foreach ($off as $rec) {
            if ($rec['state'] !== MenuRefs::MOVED || isset($openKeys[$rec['ref_key']])) {
                continue;
            }
            $ids[$rec['ids'][0]] = $rec['ref_key'];
        }

        return $ids;
    }
    /**
     * a section planted by a feature that is off stays drawn while a row of a feature that is ON sits in it (the profile reports page under the
     * Support section of a server whose customer service is closed): the closed feature's own rows are hidden one by one, the section is not
     *
     * @param array<int,string> $ids hidden id => recorded key
     * @param array<int,string> $open id => recorded key of the rows recorded by a feature that is on
     * @return array<int,string>
     */
    private function keepSectionsThatHoldAnOpenRow(array $ids, array $open): array
    {
        $sections = array_keys(array_filter($ids, fn (string $k): bool => str_starts_with($k, 'section:')));
        if ($sections === [] || $open === []) {
            return $ids;
        }
        // an id is the row's only when its uri (a section: its title) is the recorded one too, as hides() asks: the seeders hand ids out again
        foreach (DB::table('admin_menu')->whereIn('id', array_keys($open))->whereIn('parent_id', $sections)->get(['id', 'parent_id', 'title', 'uri']) as $row) {
            $key = $open[(int) $row->id];
            $theirs = str_starts_with($key, 'section:')
                ? $row->title === substr($key, 8) && trim((string) $row->uri) === ''
                : is_string($row->uri) && ltrim($row->uri, '/') === $key;
            if ($theirs) {
                unset($ids[(int) $row->parent_id]);
            }
        }

        return $ids;
    }

    /** @param array<int,string> $ids */
    private function remember(array $ids): array
    {
        $this->memo = ['at' => time(), 'ids' => $ids];

        return $ids;
    }

    /** @return string[] slugs of the features whose module is enabled */
    private function enabledSlugs(string $rawStatuses): array
    {
        $status = json_decode($rawStatuses, true);
        $status = is_array($status) ? $status : [];
        $out = [];
        foreach (self::manifests($this->modulesPath) as $dir => $m) {
            if (($status[$dir] ?? false) === true && is_string($m['slug'] ?? null)) {
                $out[] = $m['slug'];
            }
        }

        return $out;
    }

    /** @return array<string,array> module folder => decoded feature.json, for every module that has a readable one */
    public static function manifests(string $modulesPath): array
    {
        $out = [];
        foreach (glob($modulesPath . '/*/feature.json') ?: [] as $f) {
            $m = json_decode((string) file_get_contents($f), true);
            if (is_array($m)) {
                $out[basename(dirname($f))] = $m;
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }
}
