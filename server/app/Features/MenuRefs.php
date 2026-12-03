<?php

declare(strict_types=1);

namespace App\Features;

use App\Admin\Support\PanelFragmentCache;
use App\Support\SchemaProbe;
use Illuminate\Support\Facades\DB;

/**
 * Which admin_menu row a feature's menu record (feature_panel_rows, kind menu) means NOW.
 *
 * A record says the row's id AND its uri (a section: its title). A seeder that truncates and rebuilds admin_menu hands every id out again, so the id of a
 * record can point at nothing, or at a row of another page, while the page itself is still there under a new id (the menu rebuild of 11-20 left 5 such
 * records on every client: the closed feature's page stayed in the sidebar and its click was a 404). The uri is what identifies the page:
 *   ok         the recorded id is a row with the recorded uri (title and no uri for a section)
 *   moved      the id is not, and exactly ONE row has the recorded uri: that is the row (rebind() writes its id)
 *   ambiguous  more than one row has it and none is the recorded id; a SECTION whose recorded id is not its row is always this (a title is not a page: the
 *              base has sections of the same title, so the one row with that title may be the base's). Nothing is hidden by it and nothing is rewritten.
 *   gone       no row has it
 */
final class MenuRefs
{
    public const OK = 'ok';
    public const MOVED = 'moved';
    public const AMBIGUOUS = 'ambiguous';
    public const GONE = 'gone';

    /**
     * @param iterable<object{feature_slug:string,ref_key:string,ref_id:int|string|null}> $records
     * @return list<array{feature_slug:string,ref_key:string,ref_id:?int,state:string,ids:list<int>}>
     */
    public static function resolve(iterable $records): array
    {
        $records = is_array($records) ? $records : iterator_to_array($records, false);
        $uris = [];
        $titles = [];
        foreach ($records as $r) {
            $key = (string) $r->ref_key;
            if (str_starts_with($key, 'section:')) {
                $titles[substr($key, 8)] = true;
            } else {
                $uris[$key] = true;
            }
        }
        $byUri = [];
        if ($uris !== []) {
            $wanted = [];
            foreach (array_keys($uris) as $u) {
                $wanted[] = $u;
                $wanted[] = '/' . $u;
            }
            foreach (DB::table('admin_menu')->whereIn('uri', $wanted)->get(['id', 'uri']) as $row) {
                $byUri[ltrim((string) $row->uri, '/')][] = (int) $row->id;
            }
        }
        $byTitle = [];
        if ($titles !== []) {
            foreach (DB::table('admin_menu')->whereIn('title', array_keys($titles))->where(fn ($q) => $q->whereNull('uri')->orWhere('uri', ''))->get(['id', 'title', 'uri']) as $row) {
                $byTitle[(string) $row->title][] = (int) $row->id;
            }
        }

        $out = [];
        foreach ($records as $r) {
            $key = (string) $r->ref_key;
            $section = str_starts_with($key, 'section:');
            $ids = $section ? ($byTitle[substr($key, 8)] ?? []) : ($byUri[$key] ?? []);
            $recorded = $r->ref_id === null ? null : (int) $r->ref_id;
            if ($recorded !== null && in_array($recorded, $ids, true)) {
                $state = self::OK;
                $ids = [$recorded];
            } elseif (count($ids) === 1 && ! $section) {
                $state = self::MOVED;
            } elseif ($ids === []) {
                $state = self::GONE;
            } else {
                $state = self::AMBIGUOUS;
            }
            $out[] = ['feature_slug' => (string) $r->feature_slug, 'ref_key' => $key, 'ref_id' => $recorded, 'state' => $state, 'ids' => $ids];
        }

        return $out;
    }

    /** every menu record, resolved: the records that need attention are the ones whose state is not ok */
    public static function all(): array
    {
        if (! SchemaProbe::hasTable('feature_panel_rows') || ! SchemaProbe::hasTable('admin_menu')) {
            return [];
        }

        return self::resolve(DB::table('feature_panel_rows')->where('kind', 'menu')->whereNotNull('ref_id')->orderBy('feature_slug')->orderBy('ref_key')->get(['feature_slug', 'ref_id', 'ref_key']));
    }

    /**
     * Point every record whose page moved at its row. Only a record with exactly one candidate row is written; the id is the only column touched, nothing
     * is deleted. Safe to run any number of times.
     *
     * @return list<array{feature_slug:string,ref_key:string,ref_id:?int,state:string,ids:list<int>}> the records it changed (or would change, without $apply)
     */
    public static function rebind(bool $apply): array
    {
        $changed = [];
        foreach (self::all() as $rec) {
            if ($rec['state'] !== self::MOVED) {
                continue;
            }
            $changed[] = $rec;
            if ($apply) {
                DB::table('feature_panel_rows')->where(['feature_slug' => $rec['feature_slug'], 'kind' => 'menu', 'ref_key' => $rec['ref_key']])->update(['ref_id' => $rec['ids'][0]]);
            }
        }
        if ($apply && $changed !== []) {
            PanelFragmentCache::bump();
            PanelMenuGate::forget();
        }

        return $changed;
    }
}
