<?php

namespace Modules\Levels\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;

/**
 * The push and in-app messages of this feature. Their events, texts and the two user types (level_up, level_rewards) are declared in feature.json
 * (slots.notification_types): the admin edits the texts on the templates page, the user switches a type off in his notification settings, and the base
 * Notifier is the only sender (in the recipient's own language). sendSafely: the level was reached by a gift or a charge that has already happened,
 * so a failing notice is logged and never undoes it.
 */
class LevelNotifier
{
    /** The kind of a reward (ware, vip, coins) as a word of the user's language: the dictionary of the feature that owns the kind says it; a kind nobody has a word for is said as it is. */
    public static function rewardName(string $type, string $lang): string
    {
        return (string) __($type, [], $lang);
    }

    /** The user reached a level of a ladder (`$type`) that pays level rewards, and won the first one (`$reward` is its kind). */
    public function levelReward(int $userId, int $type, $level, $reward)
    {
        $user = $this->user($userId);
        if (! $user) {
            return 0;
        }

        $image = $this->picture($type, (int) $level);
        Notifier::sendSafely('levels.level_reward', $user, [
            'level' => $level,
            'reward' => self::rewardName((string) $reward, $user->lan ?? 'en'),
        ], ['image' => $image, 'icon' => $image]);
    }

    public function senderLevel(int $userId)
    {
        $user = $this->user($userId);
        if (! $user) {
            return 0;
        }

        $image = $this->picture(2, (int) $user->total_sender_level);
        Notifier::sendSafely('levels.sender_level_up', $user, ['level' => $user->total_sender_level], ['image' => $image, 'icon' => $image]);
    }

    public function receiverLevel(int $userId)
    {
        $user = $this->user($userId);
        if (! $user) {
            return 0;
        }

        $image = $this->picture(1, (int) $user->total_received_level);
        Notifier::sendSafely('levels.receiver_level_up', $user, ['level' => $user->total_received_level], ['image' => $image, 'icon' => $image]);
    }

    private function user(int $userId): ?User
    {
        $user = User::withoutProfileAppends()->where('id', $userId)->first();
        // The scope flips a GLOBAL static that outlives the request under Octane: left on, every later request on this worker serves EMPTY
        // avatars/genders app-wide (black-logo images epidemic, 2026-06-11).
        User::$withoutAppends = false;

        return $user;
    }

    /** the picture of the level on its ladder, as a full URL ('' when the ladder has none) */
    private function picture(int $type, int $level): string
    {
        $img = app(\Modules\Levels\Contracts\LevelTierCatalog::class)->find($type, $level)?->img;

        return (string) getImagePath($img);
    }
}
