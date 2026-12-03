<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Api;

use App\Models\User;
use Carbon\CarbonInterface;

/** No social feature on this server: a profile visit is not remembered. */
final class NullProfileVisits implements ProfileVisits
{
    public function queueVisit(int $visitorId, int $userId): void
    {
    }

    public function recordVisit(User $visitor, User $user): void
    {
    }

    public function logVisit(User $user, int $visitorId): void
    {
    }

    public function count(int $userId): int
    {
        return 0;
    }

    public function countBetween(array $userIds, CarbonInterface $from, CarbonInterface $to): int
    {
        return 0;
    }
}
