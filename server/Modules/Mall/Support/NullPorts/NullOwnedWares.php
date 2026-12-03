<?php

declare(strict_types=1);

namespace Modules\Mall\Support\NullPorts;

use Modules\Mall\Contracts\OwnedWares;

/** Without the bag nobody owns a product: nothing held, nothing started, nothing revoked, and a grant is refused. */
final class NullOwnedWares implements OwnedWares
{
    public function heldBy(int $userId, int $type): array
    {
        return [];
    }

    public function heldByMany(array $userIds, int $type): array
    {
        return [];
    }

    public function imagesOfHeld(array $ownerByPack, int $type): array
    {
        return [];
    }

    public function start(int $userId, int $packId): ?array
    {
        return null;
    }

    public function grantOwn(int $userId, int $type, string $image, string $name, int $days): int
    {
        throw new \LogicException('There is no bag to hold what the user owns.');
    }

    public function revoke(int $packId): bool
    {
        return false;
    }
}
