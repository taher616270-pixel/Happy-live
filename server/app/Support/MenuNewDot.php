<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The red dot on a menu row an administrator has not looked at yet.
 *
 * A row planted after the menu existed (feature install, a seeder back-fill) is `is_new`, and stays so: it also stays where it was planted (the
 * end of its level), appgo:sync-menu-order leaves it. The dot is per administrator: it goes for the admin who opens the page (`seen()`) or moves/saves
 * the row (`seenBy()`), recorded in admin_menu_seen, so one admin opening a page does not take the dot from another.
 */
final class MenuNewDot
{
    public static function enabled(): bool
    {
        return SchemaProbe::hasColumn('admin_menu', 'is_new');
    }

    public const SETTLED_KEY = 'menu_settled_at';

    /** @return array<string,int> the column to add to a planted row (empty before the migration ran, and before the menu is settled) */
    public static function planted(): array
    {
        return self::enabled() && self::settled() ? ['is_new' => 1] : [];
    }

    private static bool $settledMemo = false;

    /** The marker exists: someone has opened the panel (or the migration found a system already in use), so what is planted from now on is news. */
    public static function settled(): bool
    {
        if (self::$settledMemo) {
            return true;
        }
        if (! SchemaProbe::hasTable('settings')) {
            return false;
        }

        return self::$settledMemo = DB::table('settings')->where('key', self::SETTLED_KEY)->exists();
    }

    /** Writes the marker once (the first successful panel page of an admin, MarkMenuPageSeen); a second call changes nothing. */
    public static function settle(): void
    {
        if (self::settled() || ! SchemaProbe::hasTable('settings')) {
            return;
        }
        DB::table('settings')->insert(['key' => self::SETTLED_KEY, 'value' => now()->toDateTimeString(), 'created_at' => now(), 'updated_at' => now()]);
        self::$settledMemo = true;
    }

    /** @internal tests: the answer is remembered per process once true */
    public static function forgetSettled(): void
    {
        self::$settledMemo = false;
    }

    /**
     * Whether this admin has the dot on a row: it is new and he has not seen it. Rows he has seen are read once per request.
     *
     * @return list<int> the ids of the rows this admin has seen
     */
    public static function seenIds(int $adminId): array
    {
        if (! SchemaProbe::hasTable('admin_menu_seen')) {
            return [];
        }
        $memo = request()->attributes->get('menu_seen_ids');
        if (! is_array($memo) || ($memo['admin'] ?? null) !== $adminId) {
            $memo = ['admin' => $adminId, 'ids' => DB::table('admin_menu_seen')->where('admin_id', $adminId)->pluck('menu_id')->map(fn ($v) => (int) $v)->all()];
            request()->attributes->set('menu_seen_ids', $memo);
        }

        return $memo['ids'];
    }

    /** The admin opened the page at this admin-relative uri: only a page that has a dot for him writes anything. */
    public static function seen(string $uri, int $adminId): void
    {
        $uri = trim($uri, '/');
        if ($uri === '' || ! self::enabled() || ! SchemaProbe::hasTable('admin_menu_seen')) {
            return;
        }
        $ids = DB::table('admin_menu')->where('is_new', 1)->where('uri', $uri)->pluck('id')->map(fn ($v) => (int) $v)->all();
        self::markSeen($adminId, array_values(array_diff($ids, self::seenIds($adminId))));
    }

    /** The admin moved or saved these rows: they are seen by him. Writes nothing for a row that is not new or that he has seen. */
    public static function seenBy(int $adminId, array $menuIds): void
    {
        if (! self::enabled() || ! SchemaProbe::hasTable('admin_menu_seen') || $menuIds === []) {
            return;
        }
        $new = DB::table('admin_menu')->whereIn('id', $menuIds)->where('is_new', 1)->pluck('id')->map(fn ($v) => (int) $v)->all();
        self::markSeen($adminId, array_values(array_diff($new, self::seenIds($adminId))));
    }

    /** @param list<int> $ids */
    private static function markSeen(int $adminId, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        DB::table('admin_menu_seen')->insertOrIgnore(array_map(fn (int $id) => ['admin_id' => $adminId, 'menu_id' => $id, 'created_at' => now()], $ids));
        request()->attributes->remove('menu_seen_ids');
        // only this admin's sidebar is drawn again (the cache key holds his id)
        \App\Admin\Support\PanelFragmentCache::bumpAdmin($adminId);
    }
}
