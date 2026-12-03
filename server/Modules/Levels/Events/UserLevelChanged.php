<?php

declare(strict_types=1);

namespace Modules\Levels\Events;

/**
 * one of a user's three stored levels moved - by a gift, a purchase, a recharge,
 * the panel, a recalculation command.
 *
 * `kind` is the column, as a constant: KIND_SENDER (users.sender_level), KIND_RECEIVED (users.received_level),
 * KIND_CHARGE (users.charge_level). It is the stored level, not the displayed one: a panel override (sub_*_level) is not
 * added in. `oldLevel` and `newLevel` are always different, and may go down (a ladder edit, an admin override).
 *
 * Dispatched AFTER the transaction that wrote the level committed (immediately when there is none), once per write, in
 * write order: two moves in one transaction give two events, old->mid then mid->new. Listeners run with no transaction of
 * the base open and read the user's current state, not a snapshot. Use (userId, kind, newLevel) as the idempotency key
 * of a reward: the same level can be reached again after a drop.
 * A user CREATED with a level already set (the panel's create form) fires UserRegistered only: the starting level is not a change,
 * so a listener that needs it reads it on UserRegistered. A listener that throws is logged and swallowed
 * (App\Support\AfterCommit), it never fails the gift or the charge that moved the level.
 */
final class UserLevelChanged
{
    public const KIND_SENDER = 'sender';
    public const KIND_RECEIVED = 'received';
    public const KIND_CHARGE = 'charge';

    /** column on users => kind */
    public const COLUMNS = [
        'sender_level' => self::KIND_SENDER,
        'received_level' => self::KIND_RECEIVED,
        'charge_level' => self::KIND_CHARGE,
    ];

    public function __construct(
        public readonly int $userId,
        public readonly string $kind,
        public readonly int $oldLevel,
        public readonly int $newLevel,
    ) {
    }

    /** The one way the base raises it: no event when the level did not move, and always after the commit. */
    public static function dispatchAfterCommit(int $userId, string $kind, int $oldLevel, int $newLevel): void
    {
        if ($oldLevel === $newLevel) {
            return;
        }

        $event = new self($userId, $kind, $oldLevel, $newLevel);
        \App\Support\AfterCommit::guarded(fn () => event($event), 'UserLevelChanged listener failed after commit', ['user_id' => $userId, 'kind' => $kind]);
    }
}
