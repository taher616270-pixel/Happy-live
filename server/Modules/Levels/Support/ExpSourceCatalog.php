<?php

declare(strict_types=1);

namespace Modules\Levels\Support;

use App\Admin\Support\PanelSlots;
use Illuminate\Support\Facades\DB;

final class ExpSourceCatalog
{
    public const PLACE = 'levels.exp_sources';

    public const LADDERS = ['wealth', 'charm'];

    /** The sources of a grant by hand are not a rate: they always give exactly the points asked, so the sources page neither lists nor changes them. */
    public const MANUAL_PREFIX = 'levels.admin_';

    /**
     * A feature declares where its exp comes from, from its provider's boot().
     *
     * @param string $key unique, `<area>.<what>` lower case
     * @param string $nameKey translation key of the name the admin sees
     * @param int|null $fixedAmount exp of one occurrence when the source decides it (30 new chats = 100); null = the caller passes the amount (1 coin = 1 exp)
     * @param string $ladder wealth (the sender) or charm (the receiver)
     */
    public static function register(string $key, string $owner, string $nameKey, string $ladder, float $multiplier = 1.0, ?int $fixedAmount = null): void
    {
        if (! in_array($ladder, self::LADDERS, true)) {
            throw new \InvalidArgumentException("not a level ladder: {$ladder}");
        }
        PanelSlots::register(self::PLACE, $key, $owner, ['name' => $nameKey, 'ladder' => $ladder, 'multiplier' => $multiplier, 'fixed_amount' => $fixedAmount]);
    }

    /** @return array<string, array{key:string, name:string, ladder:string, multiplier:float, fixed_amount:int|null, enabled:bool, daily_cap:int|null}> */
    public static function rows(): array
    {
        $saved = DB::table('f_levels__exp_source_settings')->get()->keyBy('source');
        $rows = [];
        foreach (PanelSlots::all(self::PLACE) as $key => $entry) {
            $setting = str_starts_with($key, self::MANUAL_PREFIX) ? null : $saved->get($key);
            $rows[$key] = [
                'key' => $key,
                'name' => (string) $entry['name'],
                'ladder' => (string) $entry['ladder'],
                'fixed_amount' => $setting && $setting->fixed_amount !== null ? (int) $setting->fixed_amount : ($entry['fixed_amount'] ?? null),
                'multiplier' => $setting && $setting->multiplier !== null ? (float) $setting->multiplier : (float) $entry['multiplier'],
                'enabled' => $setting ? (bool) $setting->enabled : true,
                'daily_cap' => $setting && $setting->daily_cap_per_user !== null ? (int) $setting->daily_cap_per_user : null,
            ];
        }

        return $rows;
    }

    /** The sources the admin sets the rate of (everything but the manual grants). */
    public static function adjustable(): array
    {
        return array_filter(self::rows(), fn ($row) => ! str_starts_with($row['key'], self::MANUAL_PREFIX));
    }

    public static function find(string $key): ?array
    {
        return self::rows()[$key] ?? null;
    }
}
