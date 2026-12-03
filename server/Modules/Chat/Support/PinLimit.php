<?php

namespace Modules\Chat\Support;

use App\Admin\Support\PanelSlots;
use App\Models\Config;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class PinLimit
{
    public const KEY = 'chat_pin_limit';

    public const DEFAULT = 3;

    public const PLACE = 'chat.pin_limit';

    public static function base(): int
    {
        $stored = (int) Cache::rememberForever(self::KEY, fn () => Config::where('name', self::KEY)->value('value') ?? self::DEFAULT);

        return $stored >= 1 ? $stored : self::DEFAULT;
    }

    public static function for(User $user): int
    {
        $limit = self::base();
        foreach (PanelSlots::all(self::PLACE) as $entry) {
            $limit = max($limit, (int) ($entry['limit'])($user));
        }

        return $limit;
    }
}
