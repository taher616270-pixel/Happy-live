<?php

namespace Modules\Vip\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The extra chats a user may pin to the top of his chat list: the largest limit among the levels of his active VIPs, 0 when he has none. */
final class ChatPinLimit
{
    private static ?bool $hasColumn = null;

    public static function forUser(User $user): int
    {
        self::$hasColumn ??= Schema::hasColumn('o_vips', 'chat_pin_limit');
        if (! self::$hasColumn || (int) $user->id <= 0) {
            return 0;
        }

        return (int) DB::table('users_vips as uv')
            ->join('o_vips as o', 'o.id', '=', 'uv.vip_id')
            ->where('uv.user_id', $user->id)
            ->where('uv.is_used', 1)
            ->whereNull('uv.deleted_at')
            ->where(fn ($q) => $q->where('uv.expire', 0)->orWhere('uv.expire', '>=', now()->timestamp))
            ->max('o.chat_pin_limit');
    }
}
