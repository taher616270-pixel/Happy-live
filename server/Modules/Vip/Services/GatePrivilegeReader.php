<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Models\User;
use Modules\Vip\Support\Privileges\PreloadsPrivileges;
use Modules\Vip\Support\Privileges\PrivilegeReader;

/** The base's PrivilegeReader port answered by the VIP PrivilegeGate. A permission question, never touches a balance. */
final class GatePrivilegeReader implements PrivilegeReader, PreloadsPrivileges
{
    public function preload(array $userIds): void
    {
        PrivilegeGate::make()->preload($userIds);
    }

    public function has(User|int|string|null $user, int $type): bool
    {
        $gate = PrivilegeGate::make();

        return $user instanceof User ? $gate->has($user, $type) : $gate->hasForId($user, $type);
    }

    public function color(User|int|string|null $user, int $type): string
    {
        $gate = PrivilegeGate::make();
        if (! $user instanceof User) {
            $id = is_numeric($user) ? (int) $user : 0;
            $user = $id > 0 ? User::query()->find($id) : null;
        }

        return $user ? $gate->color($user, $type) : '';
    }
}
