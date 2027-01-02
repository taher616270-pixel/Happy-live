<?php

namespace Modules\Targets\Ports;

use App\Models\User;
use DateTimeInterface;

/**
 * PORT UnitTargets: the unit target system, the second way the agencies feature can pay a host for the diamonds he
 * receives. The base, the gifts and the agencies feature ask it; the targets add-on of agencies answers it. A server without the
 * add-on pays by the tiered ladder only: the system is always 'tiered', nothing is accrued, and no offsets or carries exist.
 */
interface UnitTargets
{
    /** the period_type the unit windows are filed under in the earnings tables (a tiered row never has it) */
    public const PERIOD_TYPE = 'unit';

    public function isUnit(): bool;

    /** 'tiered' or 'unit' */
    public function current(): string;

    /** diamonds returned to the tiered engine by a switch back, credited between two instants */
    public function returnedCarry(int $userId, int $agencyId, DateTimeInterface $start, DateTimeInterface $end): int;

    /** diamonds the ladder must not count again because they were already paid as units, between two instants */
    public function paidAsUnits(int $userId, int $agencyId, DateTimeInterface $start, DateTimeInterface $end): int;

    /** the unit card of the host's daily report; null when the unit system is not the live one */
    public function hostStats(User $host): ?array;

    /** counts the diamonds of one gift toward the receiver's unit (queued after the gift's own commit); nothing at all on the tiered system */
    public function accrueGift(User $receiver, int $totalCoins, ?int $sentAt): void;
}
