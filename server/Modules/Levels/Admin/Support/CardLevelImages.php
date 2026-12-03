<?php

declare(strict_types=1);

namespace Modules\Levels\Admin\Support;

use App\Admin\Support\PanelSlots;
use App\Models\User;

/**
 * The two level badges beside a user's name on the panel's user cards (receiver first, then sender): the place PanelSlots 'user.card_badge',
 * which the base's cards draw and this feature fills. A relation the list already loaded is used as it is; otherwise the badge is looked up in
 * the ladders, once per request (a grid row would otherwise ask for each badge with a query of its own).
 */
final class CardLevelImages
{
    public static function register(): void
    {
        PanelSlots::register('user.card_badge', 'levels', 'levels', ['badges' => fn (User $user): array => [
            ['src' => self::image($user, 'receiverLevel', 'received_level', 1), 'title' => 'Receiver Level'],
            ['src' => self::image($user, 'senderLevel', 'sender_level', 2), 'title' => 'Sender Level'],
        ]]);
        \App\Support\FeatureCalls::register('levels.user_badge_image', 'levels', fn (?User $user, string $side): string => $user === null ? '' : (string) ($user->{$side === 'receiver' ? 'receiverLevel' : 'senderLevel'}?->img ?? ''));
    }

    private static function image(User $user, string $relation, string $column, int $type): string
    {
        if ($user->relationLoaded($relation)) {
            return $user->{$relation}?->img ?? '';
        }

        $level = $user->{$column} ?? null;

        if ($level === null) {
            return '';
        }

        // held on the request object, which does not outlive the request (a static would, under Octane, and a changed ladder would linger)
        $attributes = request()->attributes;
        if (! $attributes->has('levels.card_tiers')) {
            $byKey = [];
            $ladders = \App\Support\UserPayload::value(null, 'level_ladders', null, new \Illuminate\Support\Collection());
            foreach (collect([...($ladders->get(1) ?? []), ...($ladders->get(2) ?? [])])->sortBy('id') as $tier) {
                $byKey[$tier->type . '|' . $tier->level] ??= $tier->img;
            }
            $attributes->set('levels.card_tiers', $byKey);
        }

        return $attributes->get('levels.card_tiers')[$type . '|' . $level] ?? '';
    }
}
