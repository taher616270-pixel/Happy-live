<?php

namespace Modules\GamesUtd\Services;

use App\Models\User;
use App\Services\AppFeatureService;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\UnlockConditions;

/**
 * Who sees the games. `/my-data` sends the answer as `game_available` and the app follows it.
 *
 * The games are hidden by default. The first time a user meets ANY condition registered in `games.unlock_conditions`
 * (UnlockConditions), they open for him for good: the moment is written to f_games__unlocks, and they stay open after
 * the condition is gone.
 *
 * The admin's switch on the user (users.can_play: 2 = always show, 3 = always hide) wins over everything.
 */
class GamesVisibility
{
    public const FORCE_SHOW = 2;
    public const FORCE_HIDE = 3;

    /** @var array<int,bool> unlocked users seen in this request */
    private array $known = [];

    /**
     * @param  bool  $record  false = read only: a condition that is met shows the games but nothing is written (a user card of someone else)
     * @return array{unlocked: bool, met: ?string, override: ?bool, visible: bool}
     */
    public function decide(User $user, bool $record = true): array
    {
        $override = match ((int) $user->can_play) {
            self::FORCE_SHOW => true,
            self::FORCE_HIDE => false,
            default => null,
        };

        $unlocked = $this->isUnlocked((int) $user->getKey());
        $met = null;
        if (! $unlocked && $user->getKey() !== null) {
            $met = UnlockConditions::firstMet((int) $user->getKey());
            if ($met !== null) {
                if ($record && $this->unlock((int) $user->getKey(), $met) && $override !== false && AppFeatureService::isEnable('games_utd')) {
                    Notifier::sendSafely('games_utd.opened', (int) $user->getKey());
                }
                $unlocked = true;
            }
        }

        return ['unlocked' => $unlocked, 'met' => $met, 'override' => $override, 'visible' => $override ?? $unlocked];
    }

    public function visible(User $user): bool
    {
        return $this->decide($user)['visible'];
    }

    /** The same answer without writing anything, for another person's card. */
    public function seen(User $user): bool
    {
        return $this->decide($user, false)['visible'];
    }

    public function isUnlocked(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return $this->known[$userId] ??= DB::table('f_games__unlocks')->where('user_id', $userId)->exists();
    }

    /**
     * Opens the games for this user for good; the first condition that did it is kept.
     *
     * @return bool whether they were closed until now, so two requests at once tell him once
     */
    public function unlock(int $userId, string $conditionKey): bool
    {
        $opened = DB::table('f_games__unlocks')->insertOrIgnore(['user_id' => $userId, 'condition_key' => $conditionKey, 'unlocked_at' => now()]);
        $this->known[$userId] = true;

        return $opened === 1;
    }
}
