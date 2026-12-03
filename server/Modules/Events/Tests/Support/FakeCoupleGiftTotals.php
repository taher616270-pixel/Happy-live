<?php

namespace Modules\Events\Tests\Support;

use Modules\CP\Ports\CoupleGiftTotals;
use Modules\CP\Ports\CoupleTotal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as PaginatorContract;
use Illuminate\Pagination\LengthAwarePaginator;

/** A CoupleGiftTotals test double that answers nothing; a test overrides only the question it is about. */
abstract class FakeCoupleGiftTotals implements CoupleGiftTotals
{
    public function topCouples(\DateTimeInterface $from, \DateTimeInterface $to, array $giftIds, int $limit): array
    {
        return [];
    }

    public function pageOfCouples(\DateTimeInterface $from, \DateTimeInterface $to, array $giftIds, int $perPage): PaginatorContract
    {
        return new LengthAwarePaginator([], 0, max(1, $perPage));
    }

    public function coupleOf(int $userId): ?CoupleTotal
    {
        return null;
    }

    public function isTogether(int $userOneId, int $userTwoId): bool
    {
        return true;
    }

    public function areTogether(array $pairs): array
    {
        return array_map(fn ($pair) => $this->isTogether((int) $pair[0], (int) $pair[1]), $pairs);
    }

    public function totalOf(int $cpId, \DateTimeInterface $from, \DateTimeInterface $to, array $giftIds): int
    {
        return 0;
    }

    public function couplesAbove(\DateTimeInterface $from, \DateTimeInterface $to, array $giftIds, int $total): int
    {
        return 0;
    }
}
