<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The charge ladder (level_tiers type 5) when no levels_charge add-on is
 * installed.
 *
 * The levels package draws wealth and charm itself; its third ladder,
 * charge, is an add-on (`levels_charge`) whose package is not in this
 * install, so nobody answered its calls: the panel's Charge tab was
 * hidden (VipController asks FeatureCalls::has('levels_charge.users_level')),
 * the app's levels screen showed two tabs, and GET user-levels carried no
 * charge_level section. The ladder data itself is already here: type 5
 * rows are read by levels/badges, and users.charge_level /
 * total_charge_coins are base columns.
 *
 * This bridge answers the add-on's own calls, exactly as the levels
 * FEATURE.md documents them, only while no Modules/LevelsCharge exists
 * on disk, so installing the add-on later takes the names back without a
 * duplicate-registration clash. It invents no ladder: type 5 rows are
 * whatever the panel holds (empty until the admin adds them, like the
 * wealth and charm ladders).
 */
final class LevelsChargeBridge
{
    public static function register(): void
    {
        if (is_dir(base_path('Modules/LevelsCharge')) || FeatureCalls::has('levels_charge.users_level')) {
            return;
        }

        FeatureCalls::register('levels_charge.users_level', 'base', fn ($user) => self::usersLevel($user));
        FeatureCalls::register('levels_charge.charge_levels', 'base', fn ($ids) => self::chargeLevels((array) $ids));
        FeatureCalls::register('levels_charge.level_images', 'base', fn ($ids) => self::levelImages((array) $ids));
        FeatureCalls::register('levels_charge.level_pictures', 'base', fn () => self::levelPictures());
        FeatureCalls::register('levels_charge.relations', 'base', fn () => null);

        UserPayload::extend('users_level', 'base', fn ($user) => ['charge_level' => self::usersLevel($user)]);
    }

    /** @return list<object{level:int,exp:int,img:string}> type 5 rows, by exp */
    private static function tiers(): array
    {
        if (! SchemaProbe::hasTable('level_tiers')) {
            return [];
        }

        return DB::table('level_tiers')->where('type', 5)->orderBy('exp')->orderBy('level')
            ->get(['level', 'exp', 'img'])
            ->map(fn ($t) => (object) ['level' => (int) $t->level, 'exp' => (int) $t->exp, 'img' => (string) $t->img])
            ->all();
    }

    /**
     * The charge_level section of GET user-levels, in the shape the app
     * reads (current_level/current_exp/next_level/remaining/progress).
     * A stored null level is not level 0: no picture, and the next step
     * is the ladder's first row.
     */
    public static function usersLevel($user): array
    {
        $tiers = self::tiers();
        $stored = $user->charge_level ?? null;
        $exp = (int) ($user->total_charge_coins ?? 0) + (int) ($user->sub_charger_coins ?? 0);

        $current = null;
        $next = null;
        foreach ($tiers as $tier) {
            if ($stored !== null && $tier->level === (int) $stored) {
                $current = $tier;
            }
            if ($next === null && ($current !== null || $stored === null) && ($current === null || $tier->exp > $current->exp)) {
                $next = $tier;
            }
        }
        if ($stored !== null && $current === null) {
            // stored level has no row (ladder not seeded yet): next is the
            // first row above the exp, like the other ladders read
            foreach ($tiers as $tier) {
                if ($tier->exp > $exp) {
                    $next = $tier;
                    break;
                }
            }
        }

        $currentExp = $current?->exp ?? 0;
        $nextExp = $next?->exp ?? $currentExp;
        $progress = $next === null
            ? 1.0
            : ($nextExp > $currentExp ? max(0.0, min(1.0, ($exp - $currentExp) / ($nextExp - $currentExp))) : 0.0);

        return [
            'current_level' => $stored === null ? 0 : (int) $stored,
            'current_img' => $current?->img ?? '',
            'current_exp' => $exp,
            'next_level' => $next?->level ?? ($stored === null ? 0 : (int) $stored),
            'next_exp' => $nextExp,
            'remaining' => $next === null ? 0 : max(0, $nextExp - $exp),
            'progress' => $progress,
            'exp_charge' => self::expCharge(),
        ];
    }

    private static function expCharge(): float
    {
        if (! SchemaProbe::hasTable('configs')) {
            return 1.0;
        }
        $value = DB::table('configs')->where('name', 'exp_charge_percentage')->value('value');

        return $value === null ? 1.0 : (float) $value;
    }

    /** @return array<int,int> user id => stored charge level (0 when none) */
    private static function chargeLevels(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === [] || ! SchemaProbe::hasColumn('users', 'charge_level')) {
            return [];
        }

        return DB::table('users')->whereIn('id', $ids)->pluck('charge_level', 'id')
            ->map(fn ($level) => (int) $level)->all();
    }

    /** @return array<int,string> user id => charge badge picture ('' when none) */
    private static function levelImages(array $ids): array
    {
        $pictures = self::levelPictures();
        $out = [];
        foreach (self::chargeLevels($ids) as $id => $level) {
            $out[$id] = $pictures[$level] ?? '';
        }

        return $out;
    }

    /** @return array<int,string> level => picture, highest-exp row of a level wins */
    private static function levelPictures(): array
    {
        $out = [];
        foreach (self::tiers() as $tier) {
            $out[$tier->level] = $tier->img;
        }

        return $out;
    }
}
