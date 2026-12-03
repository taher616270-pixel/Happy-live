<?php

namespace Modules\Levels\Admin\Support;

use App\Admin\Support\PanelSlots;
use App\Models\User;

/** The sender and receiver level pictures beside the name on an app user's profile in the country, region and BD portals ('profile.row' slot; the base profile page names no level). */
final class ProfileLevelRows
{
    public static function register(): void
    {
        foreach ([['sender', 'level', 'senderLevel', 5], ['receiver', 'Receiver Level', 'receiverLevel', 6]] as [$key, $label, $relation, $order]) {
            PanelSlots::register('profile.row', $key . '_level', 'levels', [
                'label' => $label,
                'order' => $order,
                'plain' => true,
                'visible' => fn () => true,
                'html' => function (User $user) use ($label, $relation): string {
                    $image = $user->{$relation}?->img;

                    return $image ? '<img class="pnl-levelimg" src="' . e(getImagePath($image)) . '" alt="' . e(__($label)) . '">' : '';
                },
            ]);
        }
    }
}
