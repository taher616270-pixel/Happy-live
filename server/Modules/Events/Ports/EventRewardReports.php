<?php

declare(strict_types=1);

namespace Modules\Events\Ports;

/**
 * PORT (events): the admin/report view of event prizes already handed out, and taking one back.
 *
 * `$type` for list(): weekly_star | pk_event. For reclaim(): weekly | pk. Anything else is not a prize.
 * list() returns plain arrays - ['items' => list<array>, 'total' => int] - never a Resource or a paginator, so the base
 * decides the response shape. reclaim() returns true only when the prize is gone AND what it granted was taken back (or
 * there was nothing left to claim); false means the prize is left standing and the caller must say so.
 *
 * Without the events feature the default (Modules\Events\Ports\NullEventRewardReports) lists nothing and reclaims
 * nothing: reclaim() is false, because "reclaimed" would be a lie.
 */
interface EventRewardReports
{
    /** @return array{items: list<array<string,mixed>>, total: int} */
    public function list(string $type, ?int $id, int $perPage, int $page): array;

    public function reclaim(string $type, int $rewardId): bool;

    /**
     * The coin prizes of the events this user received, as the rows of the app's coin report:
     * ['id', 'type' ('events'), 'diamonds', 'operation_no', 'created_at']. `$startDate`/`$endDate` narrow
     * created_at by day and only apply when BOTH are given. Plain arrays, never a Resource. A base without the events
     * feature has none. The rows other features add (the daily prize's) are Modules\Wallet\Support\UserCoinReportSources, not this port.
     *
     * @return list<array<string,mixed>>
     */
    public function userCoinReport(int $userId, ?string $startDate, ?string $endDate): array;
}
