<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * The prize rows an event add-on keeps in its own table, for the two things the events feature does with prizes in general: the
 * take-back (EventRewardReportsService::reclaimOrReason) and the listing (EventRewardReportsService::list). The weekly star's and the
 * event period's prizes live in the events feature's own table and need no registration.
 *
 *   EventRewardKinds::registerReclaim('pk', 'pk_event', 'pk-event', fn (int $id) => ..., fn ($row) => ..., fn () => UserCoinLogType::PK);
 *   EventRewardKinds::registerList('pk_event', 'pk_event', fn (?int $id, int $perPage, int $page): array => [...]);
 *
 * A kind nobody registered answers "reward not found" (take-back) or an empty list, as a prize of an add-on that is not installed does.
 * One key belongs to one owner; the same owner again replaces quietly.
 */
final class EventRewardKinds
{
    /** @var array<string, array{owner: string, receive: string, find: Closure, winner: Closure, log: Closure}> */
    private static array $reclaim = [];

    /** @var array<string, array{owner: string, list: Closure}> */
    private static array $lists = [];

    /**
     * @param Closure(int): ?object $find locks and returns the prize row (it runs inside the caller's transaction)
     * @param Closure(object): ?object $winner the user the prize went to
     * @param Closure(): mixed $coinLogType the ledger type a coin prize was paid with
     */
    public static function registerReclaim(string $kind, string $owner, string $receiveType, Closure $find, Closure $winner, Closure $coinLogType): void
    {
        self::guard('take-back kind', $kind, $owner, self::$reclaim[$kind]['owner'] ?? null);
        self::$reclaim[$kind] = ['owner' => $owner, 'receive' => $receiveType, 'find' => $find, 'winner' => $winner, 'log' => $coinLogType];
    }

    /** @param Closure(?int, int, int): array{items: list<array<string,mixed>>, total: int} $list receives (id, perPage, page) */
    public static function registerList(string $type, string $owner, Closure $list): void
    {
        self::guard('list type', $type, $owner, self::$lists[$type]['owner'] ?? null);
        self::$lists[$type] = ['owner' => $owner, 'list' => $list];
    }

    /** @return array{owner: string, receive: string, find: Closure, winner: Closure, log: Closure}|null */
    public static function reclaim(string $kind): ?array
    {
        return self::$reclaim[$kind] ?? null;
    }

    public static function list(string $type): ?Closure
    {
        return self::$lists[$type]['list'] ?? null;
    }

    public static function forget(string $owner): void
    {
        self::$reclaim = array_filter(self::$reclaim, fn (array $r) => $r['owner'] !== $owner);
        self::$lists = array_filter(self::$lists, fn (array $r) => $r['owner'] !== $owner);
    }

    private static function guard(string $what, string $key, string $owner, ?string $taken): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new InvalidArgumentException("EventRewardKinds: '{$key}' is not a {$what}");
        }
        if ($taken !== null && $taken !== $owner) {
            throw new LogicException("EventRewardKinds: {$what} '{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
    }
}
