<?php

namespace Modules\Targets\Services\Earnings;

use App\Support\Boundaries;
use Modules\Targets\Entities\UnitTargetAccrual;
use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetDiamondOffset;
use Modules\Targets\Entities\UnitTargetPayout;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Entities\UnitTargetSystemChange;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The unit system's engine.
 *
 * The rules, in order: (1) one open counter per host, with no periods; (2) every diamond the host receives raises it, from any
 * source; (3) each full unit pays the host the policy's amount, and the agency and the BD theirs; (4) the remainder carries to the
 * next unit and is never lost; (5) a switch of the system resets the counter.
 *
 * No money moves here. This class writes a user_target_earnings row (UnitTargetSalaryRows) and UserEarningsObserver credits the
 * wallets and the BD ledger from the change of its amounts, with an idempotency key: one path pays, so nothing is paid twice.
 * The counter has no periods, but the salary rows do (one open row per host, agency and month), because every agency and BD
 * total downstream is monthly; unit_target_payouts holds the detail of each unit.
 *
 * Concurrency: everything runs under the host's counter row lock, taken first. A unit's ordinal comes from next_sequence under
 * that lock, and UNIQUE (user_id, epoch, unit_sequence) refuses a second row for it. The lock order is the counter, then the
 * salary rows by ascending id.
 */
class UnitTargetLedger
{
    /** user_target_earnings.period_type for a row that carries unit payouts. */
    public const PERIOD_TYPE = 'unit';

    /** user_target_earnings.closed_by of a row a switch closed; HostEarningsService reads it as reopenable. */
    public const CLOSED_BY_SYSTEM_SWITCH = UserTargetEarning::CLOSED_BY_SYSTEM_SWITCH;

    public const SOURCE_GIFT = 'gift';

    /**
     * unit_target_accruals.source_type of the diamonds a switch tiered -> unit carried into the counter: the window's net
     * diamonds above the tier it achieved, paid as units at the policy in force at the switch.
     */
    public const SOURCE_SWITCH_CARRY = 'switch_carry';

    /**
     * The id of the unit_target_system_changes row that opened the current count, or 0 without a recorded switch. Cached
     * forever for the gift path and dropped by UnitTargetSystemChangeObserver when an admin switches.
     */
    public const EPOCH_CACHE_KEY = 'unit_target:epoch';

    public static function currentEpoch(): int
    {
        return (int) Cache::rememberForever(self::EPOCH_CACHE_KEY, function () {
            return (int) (UnitTargetSystemChange::query()
                ->where('to_system', UnitTargetSystem::UNIT)
                ->orderByDesc('id')
                ->value('id') ?? 0);
        });
    }

    /**
     * Whether this host earns under the agency target at all.
     *
     * The same gate as the tiered payer (HostEarningsService::calculateRegularTarget): a member of an agency, whatever his
     * users.type_user label, so a switch never pays a host the other system would not.
     */
    public static function isEligible(?User $user): bool
    {
        return $user !== null
            && (int) $user->agency_id !== 0;
    }

    /**
     * Count $diamonds toward this host's units and pay every unit they complete.
     *
     * @param int $epoch the count the diamonds were received under: a job queued before a switch carries the old one and is dropped (rule 5)
     */
    public function accrue(
        int $userId,
        int $agencyId,
        int $diamonds,
        int $epoch,
        string $sourceType,
        ?int $sourceId,
        string $accrualKey,
        ?int $occurredAt = null
    ): void {
        if ($diamonds <= 0) {
            return;
        }

        if (! $this->epochIsLive($epoch, 'accrual', $userId, $diamonds)) {
            return;
        }

        // whether the gift was carried already is asked inside the transaction, after the counter lock (countAndPay): asked before it,
        // a carry being seeded at the same time would count the gift twice
        $this->ensureCounterExists($userId, $epoch);

        // three attempts: a salary row is also written by the tiered engine, and a deadlock victim here is a gift not paid; the replay
        // re-reads the counter, so it pays what the first attempt would have
        DB::transaction(function () use ($userId, $agencyId, $diamonds, $epoch, $sourceType, $sourceId, $accrualKey, $occurredAt) {
            // the policy is read after the counter lock (countAndPay): a read before it fixes the snapshot and hides what a concurrent worker committed
            $this->countAndPay($userId, $agencyId, $diamonds, $epoch, $sourceType, $sourceId, $accrualKey, $occurredAt, null, guardCarried: true);
        }, 3);
    }

    /** A host's settlement locks the counter before it reads the window, so a gift meanwhile waits; the caller holds the transaction. */
    public function lockCounter(int $userId, int $epoch): void
    {
        // the locking read is the first read: a plain read before it would fix the snapshot and hide an accrual committed meanwhile
        $this->lockedCounter($userId, $epoch);
    }

    /**
     * Diamonds a switch tiered -> unit hands to the counter: the window's net diamonds above the tier it achieved, paid now as
     * whole units at $policy (the one in force at the switch, frozen on the queue row), the rest carried like a gift's remainder.
     *
     * Called inside the settlement's transaction, which already holds the host's tiered salary row; accrue() locks the host's
     * unit row, a different row, so the two meet only on the counter. $accrualKey makes a replay a no-op, and the offset booked
     * here keeps the tiered engine from scoring these diamonds again after a switch back.
     *
     * @return int the diamonds actually counted (0 when the key was already applied)
     */
    public function seedCarry(int $userId, int $agencyId, int $diamonds, int $epoch, string $accrualKey, ?UnitTargetPolicy $policy, ?int $occurredAt = null): int
    {
        if ($diamonds <= 0) {
            return 0;
        }

        $this->ensureCounterExists($userId, $epoch);

        return $this->countAndPay($userId, $agencyId, $diamonds, $epoch, self::SOURCE_SWITCH_CARRY, null, $accrualKey, $occurredAt, $policy);
    }

    /**
     * The one body both doors share: claim the key, raise the count, book
     * the offset, pay every unit now complete. Runs under the counter's lock,
     * which it takes itself; the caller holds the transaction.
     */
    private function countAndPay(int $userId, int $agencyId, int $diamonds, int $epoch, string $sourceType, ?int $sourceId, string $accrualKey, ?int $occurredAt, ?UnitTargetPolicy $policy, bool $guardCarried = false): int
    {
        $counter = $this->lockedCounter($userId, $epoch);

        // Under the lock: a seed committed while this accrual waited is seen here, never before it
        if ($guardCarried && $this->alreadyCarriedBySwitchReconciliation($userId, $epoch, $occurredAt)) {
            return 0;
        }

        if (! $this->claimReceipt($userId, $epoch, $diamonds, $sourceType, $sourceId, $accrualKey)) {
            return 0;
        }

        // null = the live policy, resolved under the lock; a carry passes the
        // version frozen at the switch instead.
        $policy ??= UnitTargetPolicy::inForceAt();

        $counter->counted_diamonds = (int) $counter->counted_diamonds + $diamonds;

        // every diamond counted here is offset for the tiered engine (HostEarningsService subtracts it), whether or not a unit
        // completes: a carried remainder stays with this counter (rule 4)
        UnitTargetDiamondOffset::add($userId, $agencyId, self::dayOf($occurredAt), $diamonds);

        if ($policy === null) {
            // no policy in force (switchTo() refuses it and a policy cannot be deleted): nothing is paid, and the diamonds stay counted (rule 4)
            Log::warning('UnitTargetLedger: diamonds counted with no policy in force; they are carried, not lost', [
                'user_id' => $userId,
                'diamonds' => $diamonds,
            ]);
            $counter->save();

            return $diamonds;
        }

        $unitDiamonds = (int) $policy->unit_diamonds;
        $units = intdiv(max(0, $counter->remainder()), $unitDiamonds);

        if ($units < 1) {
            $counter->save();

            return $diamonds;
        }

        $perUnit = (new UnitTargetSalaryRows())->perUnitAmounts($policy, $agencyId);

        if ($perUnit === null) {
            // a version with no amounts prices nothing: the diamonds are counted and carried, never paid at a figure nobody typed
            Log::critical('UnitTargetLedger: the policy in force carries no dollar amounts; diamonds counted, nothing paid', [
                'user_id' => $userId,
                'policy_id' => $policy->id,
            ]);
            $counter->save();

            return $diamonds;
        }

        $completedAt = Carbon::now();

        $salaryRow = (new UnitTargetSalaryRows())->apply(
            userId: $userId,
            agencyId: $agencyId,
            at: $completedAt,
            hostDelta: bcmul($perUnit['host'], (string) $units, UnitTargetPolicy::AMOUNT_SCALE),
            agencyDelta: bcmul($perUnit['agency'], (string) $units, UnitTargetPolicy::AMOUNT_SCALE),
            bdDelta: bcmul($perUnit['bd'], (string) $units, UnitTargetPolicy::AMOUNT_SCALE),
            appDelta: bcmul($perUnit['app'], (string) $units, UnitTargetPolicy::AMOUNT_SCALE),
            unitsDelta: $units,
            diamondsDelta: $units * $unitDiamonds,
            unitDiamonds: $unitDiamonds,
            remainderAfter: $counter->remainder() - ($units * $unitDiamonds),
            salaryRowId: null,
            // the BD ledger's key for this credit: the host, the count and the first unit ordinal it pays, never reused
            bdEventKey: 'unit:' . $userId . ':' . $epoch . ':' . (int) $counter->next_sequence
        );

        UnitTargetPayout::query()->create([
            'user_id' => $userId,
            'agency_id' => $agencyId,
            'epoch' => $epoch,
            // handed out under the counter's lock and never reused (see the class comment)
            'unit_sequence' => (int) $counter->next_sequence,
            'units_count' => $units,
            'reversed_units' => 0,
            'unit_target_policy_id' => (int) $policy->id,
            'unit_diamonds' => $unitDiamonds,
            'unit_amount' => $perUnit['host'],
            'agency_unit_amount' => $perUnit['agency'],
            'bd_unit_amount' => $perUnit['bd'],
            // zero: no unit pays an app share
            'app_unit_amount' => $perUnit['app'],
            'target_rate_diamonds_per_usd' => $perUnit['rate'],
            'user_target_earning_id' => $salaryRow->id,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ]);

        $counter->consumed_diamonds = (int) $counter->consumed_diamonds + ($units * $unitDiamonds);
        $counter->units_paid = (int) $counter->units_paid + $units;
        $counter->next_sequence = (int) $counter->next_sequence + $units;
        $counter->save();

        return $diamonds;
    }

    /**
     * A gift sent before the newest switch carry for this host and count was already counted by that carry (the window's net
     * diamonds not yet offset). An accrual arriving after it (a redelivered job, a queue:retry) is dropped, and logged.
     */
    private function alreadyCarriedBySwitchReconciliation(int $userId, int $epoch, ?int $occurredAt): bool
    {
        if ($occurredAt === null) {
            return false;
        }

        $newestSeed = UnitTargetAccrual::query()
            ->where('user_id', $userId)
            ->where('epoch', $epoch)
            ->where('source_type', self::SOURCE_SWITCH_CARRY)
            ->max('created_at');

        // strict: a gift sent in the very second of the seed was in the bucket the seed read, so it was carried
        if ($newestSeed === null || Carbon::parse($newestSeed)->getTimestamp() < $occurredAt) {
            return false;
        }

        Log::warning('UnitTargetLedger: dropped an accrual for a gift the switch carry had already counted', [
            'user_id' => $userId,
            'epoch' => $epoch,
            'sent_at' => $occurredAt,
            'carried_at' => $newestSeed,
        ]);

        return true;
    }

    /** The host's unit card figures; see UnitTargetProgress. Kept on the ledger for its callers. */
    public function progress(?User $user): array
    {
        return app(UnitTargetProgress::class)->of($user);
    }

    /** See UnitTargetCarryReturn; this and the two below are kept on the ledger for their callers. */
    public function returnUnpaidCarryToTheTieredEngine(int $epoch, ?string $creditedDate = null): int
    {
        return app(UnitTargetCarryReturn::class)->returnUnpaidCarryToTheTieredEngine($epoch, $creditedDate);
    }

    public function returnOneCarry(int $userId, int $epoch, ?string $creditedDate = null): int
    {
        return app(UnitTargetCarryReturn::class)->returnOneCarry($userId, $epoch, $creditedDate);
    }

    public function closeOpenUnitRows(): int
    {
        return app(UnitTargetCarryReturn::class)->closeOpenUnitRows();
    }

    /**
     * Take $diamonds back out of the counter and, when that undoes a paid unit, take the dollars back out of the row that paid them
     * (the row named by the payout, not this month's), so UserEarningsObserver reverses the wallets and the BD line the way they were paid.
     *
     * A reversal across a closed count reverses nothing, and is logged: the switch zeroed the counter.
     *
     * @internal nothing in the app takes received diamonds back yet. This is the one place a future reversal (a failed gift, a
     *           charged-back recharge) must call, instead of moving wallets directly.
     */
    public function reverse(
        int $userId,
        int $diamonds,
        int $epoch,
        string $sourceType,
        ?int $sourceId,
        string $accrualKey,
        ?int $occurredAt = null
    ): void {
        if ($diamonds <= 0) {
            return;
        }

        if (! $this->epochIsLive($epoch, 'reversal', $userId, $diamonds)) {
            return;
        }

        $this->ensureCounterExists($userId, $epoch);

        DB::transaction(function () use ($userId, $diamonds, $epoch, $sourceType, $sourceId, $accrualKey, $occurredAt) {
            $counter = $this->lockedCounter($userId, $epoch);

            if (! $this->claimReceipt($userId, $epoch, -$diamonds, $sourceType, $sourceId, $accrualKey)) {
                return;
            }

            $counter->counted_diamonds = (int) $counter->counted_diamonds - $diamonds;

            // reversed diamonds go back to the tiered engine's window too, under the agency of the newest live payout (or the host's current one)
            UnitTargetDiamondOffset::add(
                $userId,
                $this->agencyOfNewestPayout($userId, $epoch),
                self::dayOf($occurredAt),
                -$diamonds
            );

            while ((int) $counter->consumed_diamonds > (int) $counter->counted_diamonds) {
                $payout = UnitTargetPayout::query()
                    ->where('user_id', $userId)
                    ->where('epoch', $epoch)
                    ->whereColumn('reversed_units', '<', 'units_count')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($payout === null) {
                    Log::critical('UnitTargetLedger: counter fell below what was paid with no live payout left to unwind', [
                        'user_id' => $userId,
                        'epoch' => $epoch,
                        'counted' => $counter->counted_diamonds,
                        'consumed' => $counter->consumed_diamonds,
                    ]);

                    break;
                }

                $unitDiamonds = (int) $payout->unit_diamonds;
                $shortfall = (int) $counter->consumed_diamonds - (int) $counter->counted_diamonds;
                $take = min((int) ceil($shortfall / $unitDiamonds), $payout->liveUnits());

                (new UnitTargetSalaryRows())->apply(
                    userId: $userId,
                    agencyId: (int) $payout->agency_id,
                    at: Carbon::now(),
                    hostDelta: '-' . bcmul($payout->unit_amount, (string) $take, UnitTargetPolicy::AMOUNT_SCALE),
                    agencyDelta: '-' . bcmul($payout->agency_unit_amount, (string) $take, UnitTargetPolicy::AMOUNT_SCALE),
                    bdDelta: '-' . bcmul($payout->bd_unit_amount, (string) $take, UnitTargetPolicy::AMOUNT_SCALE),
                    // null on older payouts, which paid no app share
                    appDelta: '-' . bcmul((string) ($payout->app_unit_amount ?? '0'), (string) $take, UnitTargetPolicy::AMOUNT_SCALE),
                    unitsDelta: -$take,
                    diamondsDelta: -($take * $unitDiamonds),
                    unitDiamonds: $unitDiamonds,
                    remainderAfter: null,
                    salaryRowId: $payout->user_target_earning_id ? (int) $payout->user_target_earning_id : null,
                    bdEventKey: 'unit-rev:' . $payout->id . ':' . ((int) $payout->reversed_units + $take)
                );

                $payout->reversed_units = (int) $payout->reversed_units + $take;
                $payout->reversed_at = Carbon::now();
                $payout->reversal_source_type = $sourceType;
                $payout->reversal_source_id = $sourceId;
                $payout->save();

                $counter->consumed_diamonds = (int) $counter->consumed_diamonds - ($take * $unitDiamonds);
                $counter->units_paid = max(0, (int) $counter->units_paid - $take);
            }

            if ((int) $counter->counted_diamonds < 0) {
                // more reversed than was counted (diamonds from before this count, or a reversal sent twice): floored and logged, so the
                // host's next gifts do not pay for it
                Log::critical('UnitTargetLedger: a reversal took the counter below zero; floored', [
                    'user_id' => $userId,
                    'epoch' => $epoch,
                    'overshoot' => (int) $counter->counted_diamonds,
                    'source' => $sourceType . ':' . ($sourceId ?? '-'),
                ]);

                $counter->counted_diamonds = 0;
            }

            if ((int) $counter->consumed_diamonds > (int) $counter->counted_diamonds) {
                // consumed never stays above counted: a negative remainder would swallow the host's next diamonds
                Log::critical('UnitTargetLedger: consumed diamonds left above counted; clamped to keep the remainder non-negative', [
                    'user_id' => $userId,
                    'epoch' => $epoch,
                    'counted' => (int) $counter->counted_diamonds,
                    'consumed' => (int) $counter->consumed_diamonds,
                ]);

                $counter->consumed_diamonds = (int) $counter->counted_diamonds;
            }

            $counter->save();
        }, 3);
    }

    /**
     * The day an accrual belongs to: the day the gift was sent, as the diamonds themselves are dated, never the day the worker
     * runs (a queued accrual can cross a day or month boundary, and its offset would correct the wrong day). Null only for a
     * correction with no instant, where today is the answer.
     */
    private static function dayOf(?int $occurredAt): string
    {
        return $occurredAt !== null
            ? Boundaries::today(Carbon::createFromTimestamp($occurredAt))
            : Boundaries::today();
    }

    /**
     * The agency a reversal's diamonds go back to: the one the newest live payout was paid in (the agency whose share is taken
     * back), or the host's current agency.
     */
    private function agencyOfNewestPayout(int $userId, int $epoch): int
    {
        $agencyId = UnitTargetPayout::query()
            ->where('user_id', $userId)
            ->where('epoch', $epoch)
            ->orderByDesc('id')
            ->value('agency_id');

        return (int) ($agencyId ?? User::query()->whereKey($userId)->value('agency_id') ?? 0);
    }

    /**
     * Record that this delivery has been applied, or say it already was.
     *
     * The unique ordinal on unit_target_payouts cannot see the same gift counted twice (a redelivered job gets the next
     * ordinal), and a worker killed after its commit does get its job redelivered. This receipt, checked under the counter's
     * lock, is what makes each delivery count once; its unique index is the backstop.
     *
     * @return bool false when this delivery has already been applied
     */
    private function claimReceipt(
        int $userId,
        int $epoch,
        int $diamonds,
        string $sourceType,
        ?int $sourceId,
        string $accrualKey
    ): bool {
        // one statement: this runs inside the host's counter lock, and the unique index is the whole check
        $applied = UnitTargetAccrual::query()->insertOrIgnore([
            'user_id' => $userId,
            'epoch' => $epoch,
            'diamonds' => $diamonds,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'accrual_digest' => UnitTargetAccrual::digestFor($accrualKey),
            'created_at' => Carbon::now(),
        ]);

        if ($applied === 0) {
            Log::info('UnitTargetLedger: dropped a repeat delivery of an accrual already applied', [
                'user_id' => $userId,
                'accrual_key' => $accrualKey,
            ]);

            return false;
        }

        return true;
    }

    /**
     * Make sure the host has a counter row, before any transaction is open: created inside the transaction, the empty
     * SELECT ... FOR UPDATE takes a gap lock and parallel first gifts deadlock. An autocommitted INSERT IGNORE waits without
     * holding another lock, and the lock taken later is a record lock.
     */
    private function ensureCounterExists(int $userId, int $epoch): void
    {
        if (UnitTargetCounter::query()->where('user_id', $userId)->exists()) {
            return;
        }

        $openedAt = self::epochOpenedAt();

        UnitTargetCounter::query()->insertOrIgnore([
            'user_id' => $userId,
            'epoch' => $epoch,
            'counted_diamonds' => 0,
            'consumed_diamonds' => 0,
            'units_paid' => 0,
            'next_sequence' => 1,
            'opened_at' => $openedAt,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    /**
     * The host's counter row, locked, and zeroed if it belongs to a count a
     * switch has since closed. ensureCounterExists() ran first, so the row is
     * there and this lock is a record lock.
     */
    private function lockedCounter(int $userId, int $epoch): UnitTargetCounter
    {
        $counter = UnitTargetCounter::query()->where('user_id', $userId)->lockForUpdate()->first();

        if ($counter === null) {
            // a host the settlement reaches before any gift of the new count: insert, then lock again (the unique index makes two creators safe)
            UnitTargetCounter::query()->insertOrIgnore([
                'user_id' => $userId,
                'epoch' => $epoch,
                'next_sequence' => 1,
                'opened_at' => self::epochOpenedAt(),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

            $counter = UnitTargetCounter::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
        }

        if ((int) $counter->epoch !== $epoch) {
            // rule 5: nothing from before the switch counts; the old count's ordinals stay on their payout rows
            $counter->epoch = $epoch;
            $counter->counted_diamonds = 0;
            $counter->consumed_diamonds = 0;
            $counter->units_paid = 0;
            $counter->next_sequence = 1;
            $counter->opened_at = self::epochOpenedAt();
        }

        return $counter;
    }

    /** The instant the current count was opened, for the counter's record. */
    private static function epochOpenedAt(): ?CarbonInterface
    {
        $epoch = self::currentEpoch();

        if ($epoch === 0) {
            return null;
        }

        $at = UnitTargetSystemChange::query()->whereKey($epoch)->value('created_at');

        return $at ? Carbon::parse($at) : null;
    }

    /**
     * Whether work stamped with $epoch still belongs to the live count: not when the system is no longer unit, nor when a
     * switch has opened a newer count since the work was queued.
     */
    private function epochIsLive(int $epoch, string $what, int $userId, int $diamonds): bool
    {
        if (! UnitTargetSystem::isUnit()) {
            return false;
        }

        $current = self::currentEpoch();

        if ($epoch !== $current) {
            Log::warning("UnitTargetLedger: dropped a {$what} stamped with a closed count", [
                'user_id' => $userId,
                'diamonds' => $diamonds,
                'job_epoch' => $epoch,
                'current_epoch' => $current,
            ]);

            return false;
        }

        return true;
    }
}
