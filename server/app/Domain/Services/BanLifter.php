<?php

namespace App\Domain\Services;

use App\Models\Ban;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lifts bans from the panel and says what was lifted, so the one place that
 * tells the user (once, and only for rows really lifted) is shared by the
 * grid's "Lift ban" and the toolbar's "Remove bans".
 */
class BanLifter
{
    private const FULL_TYPES = ['normal', 'device'];

    /** @return array{count: int, full: bool, restrictions: string[]} */
    public static function lift(Builder $query, ?int $liftedBy, ?string $reason = null): array
    {
        $rows = (clone $query)->active()->get(['id', 'type', 'restriction']);
        $count = Ban::lift($query, $liftedBy, $reason);

        if ($count === 0) {
            return ['count' => 0, 'full' => false, 'restrictions' => []];
        }

        return [
            'count' => $count,
            'full' => $rows->contains(fn ($ban) => in_array($ban->type, self::FULL_TYPES, true)),
            'restrictions' => $rows->where('type', 'restriction')->pluck('restriction')->unique()->values()->all(),
        ];
    }

    /** Runs after the lift is committed. "You can log in" only when no full ban is left. */
    public static function notify(int $userId, array $lifted): void
    {
        $user = User::find($userId);
        if (! $user) {
            return;
        }

        if ($lifted['full'] && ! Ban::ofAccountOf($user)->whereIn('type', self::FULL_TYPES)->active()->exists()) {
            Notifier::send('account_unbanned', $user);
            app(BanEnforcer::class)->lifted($user, 'account');
        }

        foreach ($lifted['restrictions'] as $restriction) {
            Notifier::send('restriction_lifted', $user, ['what' => Notifier::restrictionName($restriction)]);
            app(BanEnforcer::class)->lifted($user, 'restriction', $restriction);
        }
    }
}
