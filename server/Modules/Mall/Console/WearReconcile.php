<?php

namespace Modules\Mall\Console;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Wear\WearService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off clean-up for #607, and the daily sweep for what ends by itself.
 *
 * Dry run is the default and writes nothing. With --apply, every user whose worn items disagree with
 * their packs is brought in line through WearService::refresh: one worn pack per type (the newest that
 * still holds its item), the others off, users.dress_N its ware or NULL. It never deletes a pack and
 * never touches anything but is_used and the dress column. Idempotent: a second run finds nothing.
 *
 * Not a migration (one client's data is a script someone runs and watches). Run it with --dry-run first.
 */
class WearReconcile extends Command
{
    protected $signature = 'wear:reconcile
        {--apply : write the fixes (without it nothing is written)}
        {--only-expired : only users whose worn pack ended (the daily sweep)}
        {--type=* : pack types to check (default 4 5 6 12)}
        {--chunk=500 : users per read}
        {--limit=0 : stop after this many users that differ (0 = no limit)}
        {--csv= : write one row per difference to this file}';

    protected $description = 'Make users.dress_N agree with the worn packs (dry run unless --apply)';

    public function handle(WearService $wear): int
    {
        // the dress types (they have a users.dress_N to compare) and the wabble 12 (no column: only "one worn, still held")
        $checkable = [...array_keys(WearService::DRESS), 12];
        $types = array_values(array_intersect(
            array_map('intval', $this->option('type') ?: $checkable),
            $checkable
        ));
        $apply = (bool) $this->option('apply');
        $limit = (int) $this->option('limit');
        $csv = $this->option('csv') ? fopen((string) $this->option('csv'), 'w') : null;
        if ($csv) {
            fputcsv($csv, ['user_id', 'type', 'problem', 'dress_before', 'worn_pack', 'worn_ware', 'used_packs']);
        }

        $found = ['worn_pack_not_held' => 0, 'multiple_worn' => 0, 'dress_without_worn_pack' => 0, 'worn_pack_without_dress' => 0, 'dress_differs' => 0];
        $users = [];
        $fixed = 0;

        foreach ($types as $type) {
            $column = WearService::DRESS[$type] ?? null;   // null: a type with no dress column (12)
            $this->candidates($type, $column, (bool) $this->option('only-expired'))
                ->chunkById(max(1, (int) $this->option('chunk')), function ($rows) use ($wear, $type, $column, $apply, $limit, &$found, &$users, &$fixed, $csv) {
                    foreach (User::query()->whereIn('id', $rows->pluck('id')->all())->get($column === null ? ['id'] : ['id', $column]) as $user) {
                        $used = Pack::query()->where('user_id', $user->id)->where('type', $type)->where('is_used', 1)->get();
                        $worn = $wear->worn($user, $type);
                        $dress = $column === null || $user->{$column} === null ? null : (int) $user->{$column};

                        $problem = match (true) {
                            $used->count() > 1 => 'multiple_worn',
                            // no column to compare: a worn pack that no longer holds its item is the only other difference
                            $column === null => ($used->count() === 1 && $worn === null && $used->first()->expire !== null) ? 'worn_pack_not_held' : null,   // an unopened pack is not ours to change
                            $worn === null && $dress !== null => 'dress_without_worn_pack',
                            $worn !== null && $dress === null => 'worn_pack_without_dress',
                            $worn !== null && (int) $worn->target_id !== $dress => 'dress_differs',
                            default => null,
                        };
                        if ($problem === null) {
                            continue;
                        }

                        $found[$problem]++;
                        $users[$user->id] = true;
                        if ($csv) {
                            fputcsv($csv, [$user->id, $type, $problem, $dress, $worn?->id, $worn?->target_id, $used->count()]);
                        }
                        if ($apply) {
                            $wear->refresh($user, $type);
                            $fixed++;
                        }
                        if ($limit > 0 && count($users) >= $limit) {
                            return false;
                        }
                    }
                });
        }

        if ($csv) {
            fclose($csv);
        }

        $this->table(['problem', 'rows'], collect($found)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $quiet = (int) \Illuminate\Support\Facades\Cache::get(WearService::QUIET_FAILURES_KEY, 0);
        if ($quiet > 0) {
            $this->warn("wears that failed under a grant and were swallowed (counter, last 30 days): {$quiet}");
        }
        $this->info(($apply ? 'fixed ' . $fixed . ' (user, type) pairs' : 'dry run: nothing written') . '; users that differ: ' . count($users));

        return self::SUCCESS;
    }

    /** User ids worth looking at for the type: they wear something, or the column says they do. */
    private function candidates(int $type, ?string $column, bool $onlyExpired)
    {
        if ($onlyExpired) {
            $validVips = \App\Support\FeatureCalls::call('vip.valid_ids_query', null);
            // the column points at something, and no pack of that type is both worn and still held
            $base = $column === null
                // no column: the users who have a worn pack of the type at all; the notExists below then keeps those whose packs are all ended
                ? DB::table('users')->select('id')->whereExists(fn ($q) => $q->select(DB::raw(1))->from('packs')->whereColumn('packs.user_id', 'users.id')->where('packs.type', $type)->where('packs.is_used', 1)->whereNull('packs.deleted_at'))
                : DB::table('users')->select('id')->whereNotNull($column);

            return $base
                ->whereNotExists(function ($q) use ($type, $validVips) {
                    $q->select(DB::raw(1))->from('packs')->whereColumn('packs.user_id', 'users.id')
                        ->where('packs.type', $type)->where('packs.is_used', 1)->whereNull('packs.deleted_at')
                        ->where(fn ($e) => $e->where('packs.expire', 0)->orWhere('packs.expire', '>=', time()))
                        // expire NULL (never opened) is NOT held here, as in PackEligibility::holdsItem(.., false) and the reader; a pack that came with a VIP is held only while that VIP is
                        // the VIP feature hands a query of the VIPs that are on (vip.valid_ids_query); without it a VIP pack counts as not held, so
                        // its user is looked at, and WearService::refresh (which asks vip.valid_ids) decides: never a wrong fix, only a longer list
                        ->where(function ($v) use ($validVips) {
                            $v->whereNull('packs.vip_user_id');
                            if ($validVips !== null) {
                                $v->orWhereIn('packs.vip_user_id', $validVips);
                            }
                        });
                });
        }

        $fromPacks = DB::table('packs')->select('user_id as id')->where('type', $type)->where('is_used', 1)->whereNull('deleted_at');
        if ($column === null) {
            return DB::query()->fromSub($fromPacks, 'c')->select('id')->distinct();
        }
        $fromColumn = DB::table('users')->select('id')->whereNotNull($column);

        return DB::query()->fromSub($fromPacks->union($fromColumn), 'c')->select('id')->distinct();
    }
}
