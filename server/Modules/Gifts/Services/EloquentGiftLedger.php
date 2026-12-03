<?php

declare(strict_types=1);

namespace Modules\Gifts\Services;

use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * PORT-GL, the real one: the gifts feature answers the base's questions about gift_logs. Each method is the query of the call site it
 * replaced (same filters, same grouping, same order), so the indexes the sites were written against still serve it:
 * (receiver_id, created_at, giftPrice), (receiver_id, sender_id, giftPrice), (the place columns the places register, created_at, giftPrice).
 * No state is kept: a worker lives for thousands of requests.
 *
 * Known differences between methods (the same as the old call sites, written down on purpose - Adam's review):
 *  - receivedTotal() truncates the sum to int; receivedTotals() and topSenders()/topGifts() round it.
 *  - closeAgencyLogs() has no upper bound (id/created_at): a gift that lands between reading a total and closing the logs is closed
 *    without being counted. The caller keeps both inside one locked transaction, as ChangeAgencyAction does.
 *  - closeAgencyLogs($r, 0) closes rows with agency_id = 0 only, while receivedTotal($r, 0) counts NULL agency rows too (COALESCE).
 *  - synthetic rows (giftId = 0, the diamond migration) are counted by the sums; a caller that must leave them out has to say so
 *    with an explicit parameter once the diamonds ledger decision lands - never by a default here.
 */
final class EloquentGiftLedger implements GiftLedger
{
    /** what recordCarry() writes in gift_logs.source_type, before the caller's key (no reader of the column filters on it) */
    private const CARRY_PREFIX = 'carry:';

    private const CARRY_KEY = '/^[a-z0-9:_.-]{1,249}$/D';

    public function logs(): object
    {
        return \Modules\Gifts\Support\Gifts\ReadOnlyBuilder::on(GiftLog::class);
    }

    public function receivedTotal(int $userId, ?int $agencyId = null, ?DateTimeInterface $from = null, ?DateTimeInterface $to = null): int
    {
        $query = GiftLog::query()->where('receiver_id', $userId);

        if ($agencyId !== null) {
            $query->whereRaw('COALESCE(agency_id, 0) = ?', [$agencyId]);
        }

        return (int) $this->window($query, $from, $to)->sum('giftPrice');
    }

    public function sentTotal(int $userId): int
    {
        return (int) GiftLog::query()->where('sender_id', $userId)->sum('giftPrice');
    }

    public function receivedTotals(array $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        $totals = array_fill_keys($ids, 0);

        if ($ids === []) {
            return $totals;
        }

        $rows = GiftLog::query()
            ->whereIn('receiver_id', $ids)
            ->groupBy('receiver_id')
            ->selectRaw('receiver_id, SUM(giftPrice) as total')
            ->pluck('total', 'receiver_id');

        foreach ($rows as $id => $total) {
            $totals[(int) $id] = (int) round((float) $total);
        }

        return $totals;
    }

    public function topSenders(int $receiverId, int $n): array
    {
        return GiftLog::query()
            ->select('sender_id')
            ->selectRaw('SUM(giftPrice) AS total')
            ->where('receiver_id', $receiverId)
            ->groupBy('sender_id')
            ->orderByDesc('total')
            ->take(max(0, $n))
            ->get()
            ->map(fn ($row) => ['sender_id' => (int) $row->sender_id, 'total' => (int) round((float) $row->total)])
            ->all();
    }

    public function topGifts(int $receiverId, int $n): array
    {
        return GiftLog::query()
            ->select('giftId')
            ->selectRaw('SUM(giftPrice) as t')
            ->where('receiver_id', $receiverId)
            ->whereHas('gift')
            ->where('giftId', '!=', 0)
            ->groupBy('giftId')
            ->orderByDesc('t')
            ->take(max(0, $n))
            ->get()
            ->map(fn ($row) => ['gift_id' => (int) $row->giftId, 'total' => (int) round((float) $row->t)])
            ->all();
    }

    public function appProfitCoins(?DateTimeInterface $from, ?DateTimeInterface $to): float
    {
        return (float) $this->window(GiftLog::query(), $from, $to)->sum('app_profit_coins');
    }

    public function closeAgencyLogs(int $receiverId, ?int $agencyId): int
    {
        return GiftLog::query()
            ->where('receiver_id', $receiverId)
            ->where('agency_id', $agencyId)
            ->update(['is_finished' => 1]);
    }

    public function giftName(int $giftLogId): string
    {
        return (string) (GiftLog::with('gift')->find($giftLogId)?->gift?->name ?? '');
    }

    public function syntheticRows(): array
    {
        return GiftLog::query()
            ->where('giftId', 0)
            ->where(LedgerNames::OWNER_COLUMN, 0)
            ->where('sender_id', 0)
            ->orderBy('id')
            ->get(['id', 'receiver_id', 'giftPrice', 'created_at'])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'receiver_id' => (int) $row->receiver_id,
                'gift_price' => (int) round((float) $row->giftPrice),
                'created_at' => (string) $row->created_at,
            ])
            ->all();
    }

    public function recordCarry(int $receiverId, int $diamonds, ?int $agencyId, ?DateTimeInterface $at, string $idempotencyKey): int
    {
        // lower-case ASCII only: gift_logs.source_type compares case-insensitively and ignores trailing spaces, so 'K1' and 'k1 ' would be
        // the same key without anyone seeing it
        if (! preg_match(self::CARRY_KEY, $idempotencyKey)) {
            throw new \InvalidArgumentException('a carry needs an idempotency key of 1-249 characters of [a-z0-9:_.-]');
        }

        $marker = self::CARRY_PREFIX . $idempotencyKey;

        $existing = GiftLog::query()->where('receiver_id', $receiverId)->where('source_type', $marker)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) GiftLog::create(array_merge([
            'giftId' => 0,
            'giftName' => '',
            LedgerNames::OWNER_COLUMN => 0,
            'giftPrice' => $diamonds,
            'giftNum' => 1,
            'sender_id' => 0,
            'receiver_id' => $receiverId,
            'source_type' => $marker,
        ], $at === null ? [] : [
            'agency_id' => $agencyId,
            'created_at' => $at,
            'updated_at' => $at,
        ]))->id;
    }

    public function eventBoard(string $side, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly, int $limit): array
    {
        $column = $this->eventColumn($side);

        $query = $this->eventRows($column, $from, $to, $giftIds, $pkOnly)
            ->selectRaw("SUM(giftPrice) as total, {$column}")
            ->groupBy($column)
            ->orderByDesc('total');

        if ($limit > 0) {
            $query->limit($limit);
        }

        return $query->get()
            ->map(fn ($row) => ['id' => (int) $row->{$column}, 'total' => (string) $row->total])
            ->values()
            ->all();
    }

    public function eventTotal(string $side, int $id, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly): int
    {
        $column = $this->eventColumn($side);

        return (int) $this->eventRows($column, $from, $to, $giftIds, $pkOnly)->where($column, $id)->sum('giftPrice');
    }

    public function eventTotalsAbove(string $side, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly, int $total): array
    {
        $column = $this->eventColumn($side);

        return $this->eventRows($column, $from, $to, $giftIds, $pkOnly)
            ->selectRaw("{$column}, SUM(giftPrice) as total")
            ->groupBy($column)
            ->havingRaw('SUM(giftPrice) > ?', [$total])
            ->pluck('total')
            ->map(fn ($t) => (string) $t)
            ->values()
            ->all();
    }

    /** the gift_logs column behind an events side; fixed here, never taken from the caller */
    private function eventColumn(string $side): string
    {
        return match ($side) {
            self::SIDE_SENDER => 'sender_id',
            self::SIDE_RECEIVER => 'receiver_id',
            self::SIDE_PLACE_OWNER, LedgerNames::LEGACY_OWNER_SIDE => LedgerNames::OWNER_COLUMN,
            default => throw new \InvalidArgumentException('Unknown events board side: ' . $side),
        };
    }

    /** @param list<int>|null $giftIds */
    private function eventRows(string $column, DateTimeInterface|string $from, DateTimeInterface|string $to, ?array $giftIds, bool $pkOnly): Builder
    {
        return GiftLog::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($giftIds !== null, fn (Builder $q) => $q->whereIn('giftId', $giftIds))
            ->when($pkOnly, fn (Builder $q) => $q->where('pk', 1))
            ->when($column === LedgerNames::OWNER_COLUMN, fn (Builder $q) => $q->where(LedgerNames::OWNER_COLUMN, '!=', 0));
    }

    /**
     * SUM(giftPrice) per $column, biggest first, a zero total left out (the limit is applied before that, as the call sites did).
     *
     * @return list<array<string, int>>
     */
    private function board(Builder $query, string $column, ?DateTimeInterface $from, ?DateTimeInterface $to, int $limit, string $idKey, string $totalKey): array
    {
        return $this->window($query, $from, $to)
            ->selectRaw("SUM(giftPrice) as exp, {$column}")
            ->groupBy($column)
            ->orderByRaw('exp desc')
            ->limit(max(0, $limit))
            ->get()
            ->reject(fn ($row) => $row->exp == 0)
            ->map(fn ($row) => [$idKey => (int) $row->{$column}, $totalKey => (int) round((float) $row->exp)])
            ->values()
            ->all();
    }

    private function window(Builder $query, ?DateTimeInterface $from, ?DateTimeInterface $to): Builder
    {
        if ($from !== null && $to !== null) {
            return $query->whereBetween('created_at', [$from, $to]);
        }

        return $query
            ->when($from !== null, fn (Builder $q) => $q->where('created_at', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('created_at', '<=', $to));
    }

    public function agencyBoard(string $side, DateTimeInterface $from, DateTimeInterface $to, int $agencyId, int $perPage, ?int $page): LengthAwarePaginator
    {
        if (! in_array($side, ['sender', 'receiver'], true)) {
            throw new \InvalidArgumentException('Unknown agency board side: ' . $side);
        }

        return $this->repository()->getByAgency($side, $from, $to, $agencyId, $side . '_id', $perPage, $page);
    }

    public function receivedObtainToday(int $userId): float
    {
        return (float) $this->repository()->getSumOfReceiverObtain($userId);
    }

    public function receivedPriceOnDay(int $userId, DateTimeInterface $from, DateTimeInterface $to, string|DateTimeInterface $day): float
    {
        return (float) $this->repository()->sumGiftPriceByReceiver($userId, $from, $to, $day);
    }

    public function receivedPriceThisMonth(array $userIds): float
    {
        return (float) $this->repository()->totalUsersGiftPrice($userIds);
    }

    public function receivedPerDay(int $userId, ?int $agencyId, DateTimeInterface $from, DateTimeInterface $to): \Illuminate\Support\Collection
    {
        return $this->repository()->getByDaily($userId, $agencyId, $from, $to);
    }

    public function receivedOnDay(int $userId, string|DateTimeInterface $day): ?object
    {
        return $this->repository()->getByDate($userId, $day);
    }

    private function repository(): \Modules\Gifts\Repositories\GiftLogRepository
    {
        return new \Modules\Gifts\Repositories\GiftLogRepository();
    }
}
