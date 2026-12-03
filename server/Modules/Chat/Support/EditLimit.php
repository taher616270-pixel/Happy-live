<?php

namespace Modules\Chat\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

final class EditLimit
{
    public const LIMITER = 'chat-edit';

    public const PER_MINUTE = 30;

    public static function limit(Request $request): Limit
    {
        return Limit::perMinute(self::PER_MINUTE)->by(self::LIMITER . ':' . ($request->user()?->id ?? $request->ip()));
    }
}
