<?php

namespace App\Classes;

class UserHandling
{
    /**
     * An account / device / network ban is in force. Custom bans forbid
     * single actions and never sign anyone out, so they are not counted here.
     */
    public function haveBan(\App\Models\User|string $who, $request): bool
    {
        return app(\App\Services\BanGuard::class)->loginBanMessage($who, $request) !== null;
    }

    public function hasReasonOfBan(\App\Models\User|string|null $who, $request): ?string
    {
        return app(\App\Services\BanGuard::class)->loginBanMessage($who, $request);
    }
}
