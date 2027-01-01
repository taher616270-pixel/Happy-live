<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use App\Admin\Support\PanelSlots;

/**
 * The reward screens that open the VIP level picker. The feature that owns a reward form says so, in its own provider:
 *
 *   PanelSlots::register('reward.screen', '<permission_name of its screen>', '<its switch>', []);
 *
 * A screen of a feature that is off or not installed is not in the list; a server where nobody registers has no screen that opens the picker.
 */
final class RewardScreens
{
    public const PLACE = 'reward.screen';

    /** @return list<string> */
    public static function names(): array
    {
        return array_map('strval', array_keys(PanelSlots::all(self::PLACE)));
    }
}
