<?php

declare(strict_types=1);

namespace App\Support\Gifts;

use App\Contracts\GiftRooms;
use Closure;

/**
 * The room a gift is sent in, as the gifts feature needs to see it: plain values, never a Room model. The feature that owns the place fills
 * it (the {@see GiftRooms} port); the gifts feature reads it, writes a few figures into it as the send goes on (the session total, the
 * lifetime diamonds) and hands it back to the port.
 *
 * Three answers are lazy because they cost a query and a send only needs them on some paths: the PK state ({@see inPk()},
 * {@see lastPk()}), the room's picture ({@see background()}) and its owner's public number ({@see ownerUid()}). They are asked once
 * and remembered.
 *
 * `$model` is the owner's own object, kept so the owner (and the add-ons that sit inside a room) can use it again
 * without a second query when the send gives it back to them. The gifts feature never reads it.
 */
final class GiftRoom
{
    private ?bool $lastPkValue = null;

    private ?bool $sessionPkValue = null;

    private ?string $backgroundImage = null;

    private string|int|null $ownerUidValue = null;

    /**
     * `$hasPassword` = the room's password reads as true (the way the in-room banner has always asked); `$passwordSet` = it is neither
     * null nor the empty string (the way the lucky banner has always asked). They differ only for a password that reads as false ("0").
     *
     * @param  array<int, int>  $micPositions  user id => seat position, for the users on a microphone (empty when the lookup did not ask)
     * @param  (Closure(): bool)|null  $lastPk  answers whether the room has a running mic-team PK
     * @param  (Closure(): bool)|null  $sessionPk  answers whether the room is in the live team PK of its session
     * @param  (Closure(): string)|null  $background  answers the room's picture
     * @param  (Closure(): (string|int))|null  $owner  answers the owner's public number (users.uid)
     */
    public function __construct(
        public readonly int $id,
        public readonly int $uid,
        public readonly string $type,
        public readonly mixed $mode,
        public readonly string $name,
        public readonly string $cover,
        public readonly bool $hasPassword,
        public readonly bool $passwordSet,
        public readonly bool $charismaOn,
        public int|float $session = 0,
        public int $lifetimeDiamonds = 0,
        public readonly array $micPositions = [],
        public readonly ?object $model = null,
        private readonly ?Closure $lastPk = null,
        private readonly ?Closure $sessionPk = null,
        private readonly ?Closure $background = null,
        private readonly ?Closure $owner = null,
        public readonly string $kind = GiftRooms::KIND_ROOM,
    ) {
    }

    /** The room has a running mic-team PK (what scores the PK bar of the room). */
    public function lastPk(): bool
    {
        return $this->lastPkValue ??= $this->lastPk !== null && (bool) ($this->lastPk)();
    }

    /** The room is in a PK of any kind: the mic-team PK, or the live team PK of its session. */
    public function inPk(): bool
    {
        return $this->lastPk() || $this->sessionPk();
    }

    /** The picture behind the room ('' when it has none). */
    public function background(): string
    {
        return $this->backgroundImage ??= $this->background === null ? '' : (string) ($this->background)();
    }

    /** The owner's public number (0 when the room has no owner to ask). */
    public function ownerUid(): string|int
    {
        return $this->ownerUidValue ??= $this->owner === null ? 0 : ($this->owner)();
    }

    /** The room's running total as the app shows it (1.2K): the lifetime diamonds, abbreviated. */
    public function sessionString(): string
    {
        return numToString($this->lifetimeDiamonds);
    }

    private function sessionPk(): bool
    {
        return $this->sessionPkValue ??= $this->sessionPk !== null && (bool) ($this->sessionPk)();
    }
}
