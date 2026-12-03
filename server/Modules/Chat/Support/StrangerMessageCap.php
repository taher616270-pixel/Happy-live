<?php

namespace Modules\Chat\Support;

use App\Models\Config;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;

final class StrangerMessageCap
{
    public const MAX_KEY = 'max_message';

    public const UNLIMITED_KEY = 'max_message_unlimited';

    public const DEFAULT_MAX = 3;

    public static function max(): int
    {
        return (int) Cache::rememberForever(self::MAX_KEY, fn () => Config::where('name', self::MAX_KEY)->first()?->value ?? self::DEFAULT_MAX);
    }

    public static function unlimited(): bool
    {
        return (string) Cache::rememberForever(self::UNLIMITED_KEY, fn () => (string) (Config::where('name', self::UNLIMITED_KEY)->value('value') ?? '0')) === '1';
    }

    public static function areFriends(int $a, int $b): bool
    {
        return (bool) FeatureCalls::call('social.is_friend', false, $a, $b);
    }

    public static function reached(int $senderId, int $recipientId, int $alreadySent): bool
    {
        if (self::unlimited() || $alreadySent < self::max()) {
            return false;
        }

        return ! self::areFriends($senderId, $recipientId);
    }
}
