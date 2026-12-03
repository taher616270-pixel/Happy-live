<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Support\UserColumns;
use Illuminate\Support\Facades\DB;

/**
 * The wallet's condition for opening the games (the games' place `games.unlock_conditions`): the user has been charged at least the amount the
 * admin set, counted as the coins charged in total plus the admin offset of the sub charger. Both columns are the wallet's (ChargeTotal writes
 * the first). 0 or unset = any charge at all, i.e. at least one coin.
 */
final class GamesRechargeCondition
{
    public const KEY = 'recharge';
    public const CONFIG = 'games_min_recharge';
    public const CONDITIONS_CLASS = 'Modules\Games\Support\UnlockConditions';

    /** registers the condition where the games are installed; nothing otherwise */
    public static function register(): void
    {
        if (! class_exists(self::CONDITIONS_CLASS)) {
            return;
        }
        (self::CONDITIONS_CLASS)::register(self::KEY, 'wallet', [
            'label' => 'games_unlock_recharge_label',
            'hint' => 'games_unlock_recharge_hint',
            'check' => [self::class, 'met'],
            'threshold' => [
                'config' => self::CONFIG,
                'default' => 0,
                'label' => 'games_unlock_recharge_threshold_label',
                'hint' => 'games_unlock_recharge_threshold_hint',
                'min' => 0,
            ],
            'order' => 20,
        ]);
    }

    public static function met(int $userId, ?int $threshold): bool
    {
        $sum = array_filter(['total_charge_coins', 'sub_charger_coins'], static fn (string $c): bool => UserColumns::has($c));
        if ($sum === []) {
            return false;
        }
        $expr = implode(' + ', array_map(static fn (string $c): string => 'COALESCE(' . $c . ', 0)', $sum));
        $charged = (int) DB::table('users')->where('id', $userId)->selectRaw("({$expr}) as charged")->value('charged');

        return $charged >= max(1, (int) $threshold);
    }
}
