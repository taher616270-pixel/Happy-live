<?php

namespace Modules\Levels\Support;

use App\Models\User;
use App\Support\UserExtensions;

/**
 * The level numbers of a user row (the diamonds behind the sender and received levels, the total levels the panel and the app read and the admin
 * overrides): User.php used to define them itself; same names, same bodies.
 */
final class UserLevelData
{
    public static function register(): void
    {
        UserExtensions::attribute('total_sender_diamonds', fn (User $u) => $u->total_diamond_send + $u->sub_sender_num, 'levels');
        UserExtensions::attribute('total_received_diamonds', fn (User $u) => $u->total_diamond_received + $u->sub_receiver_num, 'levels');

        UserExtensions::cast('received_level', 'integer', 'levels');
        UserExtensions::cast('sender_level', 'integer', 'levels');

        // the total level the panel and the app read and the admin overrides: assigning it moves the experience behind it
        UserExtensions::attribute('total_sender_level', fn (User $u) => $u->sender_level, 'levels');
        UserExtensions::attribute('total_received_level', fn (User $u) => $u->received_level, 'levels');
        UserExtensions::append('total_sender_level', 'levels');
        UserExtensions::append('total_received_level', 'levels');

        UserExtensions::mutator('total_sender_level', function (User $u, float $value) {
            $level = $u->sender_level;
            if ($level === $value) {
                return;
            }

            $u->sub_sender_level = 0;
            $u->sender_level = $value;
            $diamonds = self::tierExp(2, $value);

            $u->sub_sender_num = $diamonds - $u->total_diamond_send;
        }, 'levels');

        UserExtensions::mutator('total_received_level', function (User $u, float $value) {
            $level = $u->received_level;
            if ($level === $value) {
                return;
            }

            $u->sub_receiver_level = 0;
            $u->received_level = $value;
            $diamonds = self::tierExp(1, $value);

            $u->sub_receiver_num = ($diamonds - $u->total_diamond_received);
        }, 'levels');
    }

    /** a ladder's step, from the levels port; a level with a fraction matches no step (the level column is an integer) */
    private static function tierAt(int $type, float $level): ?\Modules\Levels\Contracts\LevelTierData
    {
        return floor($level) === $level ? app(\Modules\Levels\Contracts\LevelTierCatalog::class)->find($type, (int) $level) : null;
    }

    /** the experience a ladder's level starts at, from the levels port; a level with a fraction, or one not on the ladder, is 0 */
    public static function tierExp(int $type, float $level): int|float
    {
        return self::tierAt($type, $level)?->exp ?? 0;
    }
}
