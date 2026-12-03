<?php

namespace Modules\Chat\Support;

use App\Models\User;
use App\Support\UserPayload;

final class UserResourceParts
{
    public static function register(): void
    {
        UserPayload::extend('user_v2', 'chat', fn (User $user): array => ['chat_id' => @$user->chat_id ?: '']);
    }
}
