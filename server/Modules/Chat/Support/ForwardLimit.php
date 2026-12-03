<?php

namespace Modules\Chat\Support;

use App\Models\Language;
use App\Services\SettingsService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

final class ForwardLimit
{
    public const LIMITER = 'chat-forward';

    public const KEY = 'feature.chat.forward_per_minute';

    public const DEFAULT = 30;

    public const MAX = 600;

    public static function perMinute(): int
    {
        $value = (new SettingsService())->get(self::KEY);

        return is_numeric($value) && (int) $value >= 1 && (int) $value <= self::MAX ? (int) $value : self::DEFAULT;
    }

    public static function limit(Request $request): Limit
    {
        if (! $request->filled('forward_of')) {
            return Limit::none();
        }

        return Limit::perMinute(self::perMinute())
            ->by(self::LIMITER . ':' . ($request->user()?->id ?? $request->ip()))
            ->response(fn (Request $request) => response()->json([
                'status' => 429,
                'code' => 'forward_limit',
                'message' => __('You are forwarding too fast, try again in a minute', [], Language::forRequest($request)),
            ], 429));
    }
}
