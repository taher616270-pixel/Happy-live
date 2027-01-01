<?php

declare(strict_types=1);

namespace Modules\Vip\Support\Privileges;

use Modules\Vip\Support\Privileges\PrivilegeSwitches;

/** A base without the VIP feature: no choice is recorded, every privilege is ON. */
final class NullPrivilegeSwitches implements PrivilegeSwitches
{
    public function isOn(int $userId, int $type): bool
    {
        return true;
    }

    public function offTypes(array $userIds): array
    {
        return [];
    }

    public function set(int $userId, int $type, bool $on): void
    {
    }
}
