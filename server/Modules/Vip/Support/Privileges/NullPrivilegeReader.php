<?php

declare(strict_types=1);

namespace Modules\Vip\Support\Privileges;

use App\Models\User;
use Modules\Vip\Support\Privileges\PrivilegeReader;

/** a base without a privilege-granting feature: nobody holds any privilege */
final class NullPrivilegeReader implements PrivilegeReader
{
    public function has(User|int|string|null $user, int $type): bool
    {
        return false;
    }

    public function color(User|int|string|null $user, int $type): string
    {
        return '';
    }
}
