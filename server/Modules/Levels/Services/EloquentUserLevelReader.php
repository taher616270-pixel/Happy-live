<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Models\User;
use Modules\Levels\Contracts\UserLevelReader;
use Modules\Levels\Entities\LevelTier;
use stdClass;

/**
 * The real level reader: the experience is the one stored on the user row (the ladder's own number, written by levels.award_exp and the admin),
 * the ladder is level_tiers. It reads no other feature: a gift ledger is not needed for a badge.
 */
final class EloquentUserLevelReader implements UserLevelReader
{
    public function levelOf(User|int $user, int $type): int
    {
        $level = $this->legacyLevel($user, $type, false);

        return $level instanceof stdClass ? 0 : (int) $level;
    }

    public function badgeOf(User|int $user, int $type): string
    {
        $img = $this->legacyLevel($user, $type, true);

        return is_string($img) ? $img : '';
    }

    public function legacyLevel(mixed $user = null, mixed $type = null, bool $isImage = false): mixed
    {
        if (is_int($user)) {
            $user = User::query()->find($user);
            if (! $user) {
                return new stdClass();
            }
        }

        // type 1 is the charm ladder (received), 2 the wealth ladder (sent); 3 is answered like 2 for a caller that already asks that way
        $exp = match ($type) {
            1 => (int) ($user?->total_received_diamonds ?? 0),
            2, 3 => (int) ($user?->total_sender_diamonds ?? 0),
            default => 0,
        };

        $level = LevelTier::collectionBuilder()
            ->where('type', $type)
            ->where('exp', '<=', $exp)
            ->orderByDesc('exp')
            ->limit(1)
            ->value('level');

        if ($type == 1) {
            $level += (int) ($user?->sub_receiver_level ?? 0);
        } elseif ($type == 2) {
            $level += (int) ($user?->sub_sender_level ?? 0);
        }

        if ($isImage) {
            return $level >= 0
                ? (LevelTier::collectionBuilder()->where(['level' => $level, 'type' => $type])->value('img') ?? '')
                : '';
        }

        return $level ?: 0;
    }
}
