<?php

namespace Modules\Chat\Support;

use App\Models\User;
use App\Support\Identity\UserName;

final class ChatPeerName
{
    public static function of(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        if ($user->trashed()) {
            return __('chat::api_responses.deleted_account');
        }

        return UserName::of($user);
    }
}
