<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Models\User;
use App\Rewards\Contracts\CostedKind;
use App\Rewards\Contracts\LocalizedRewardKind;
use App\Rewards\Contracts\RevocableKind;
use App\Rewards\Contracts\RewardKind;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * What a feature that pays rewards uses: the kinds its form offers, whether a stored reward can be paid, and the payment. One entry, for
 * every kind, whoever owns it.
 *
 * Every question names the SURFACE it is asked for: the string the paying feature declares for its reward screen ('ranking', 'weekly_star'...).
 * A kind decides where it is offered ({@see RewardKind::offeredAt}) and the surface's owner may exclude a kind ({@see RewardSurfaces}), and that
 * holds in the form's list AND in payable/grant/give.
 *
 * Two ways to pay: {@see give()} is the engine (a list of items, the ledger, one transaction, the name of the payment makes it happen once);
 * {@see grant()} is the single item the first features were written against, kept as it was.
 */
final class Rewards
{
    public function __construct(
        private readonly RewardKinds $kinds,
        private readonly RewardLedger $ledger = new RewardLedger(),
    ) {
    }

    /** @return array<string,string> key => name, the kinds the admin can pick on this surface here and now */
    public function options(string $surface): array
    {
        return array_map(fn ($k) => $k->label(), $this->kinds->offeredAt($surface));
    }

    /**
     * the kinds' pickers, key => ['selectable','field','days','label']: what a form needs to open each item screen. `days` is always there, as a
     * bool: true unless the kind says `days => false` in its picker (its item carries its own duration), so a form asks for the days of the
     * kinds that have them and draws no field for the others
     */
    public function pickers(string $surface): array
    {
        $out = [];
        foreach ($this->kinds->offeredAt($surface) as $key => $kind) {
            if (($p = $kind->selectable()) !== null) {
                $out[$key] = ['days' => self::hasDays($p)] + $p + ['label' => $kind->label()];
            }
        }

        return $out;
    }

    /**
     * Why this stored reward cannot be paid now on this surface, or null when it can: its kind is served here and offered there, its item
     * exists (a stopped item counts: it is paid) and its day count is a day count (none, or 0, is the item's own duration; a negative one is
     * nothing). A kind that has no days of its own ({@see RewardKind::selectable} `days => false`) is asked without them.
     */
    public function validate(string $surface, string $kind, int|string $target, ?int $days = null): ?SkipReason
    {
        $k = $this->kinds->for($kind);
        $days = self::daysFor($k, $days);
        if (! $this->kinds->offers($k, $surface) || ! $k->available()) {
            return SkipReason::FeatureClosed;
        }
        if ($days !== null && $days < 0) {
            return SkipReason::NoDuration;
        }

        return $k->check($this->spec($kind, $target, $days));
    }

    public function payable(string $surface, string $kind, int|string $target, ?int $days = null): bool
    {
        return $this->validate($surface, $kind, $target, $days) === null;
    }

    /**
     * The engine: give every item to the user, in the order they came.
     *
     * Per item, inside ONE transaction (a savepoint when the caller already holds one): the kind must be served and offered on the surface; then
     * the ledger row is inserted by the payment's name (`{key}|{rowId}`, or `{key}:{n}` for an item with no row); no row inserted means the
     * payment was already made and the item is {@see SkipReason::Duplicate}, with no side effect; then the kind gives; a kind that skips gives
     * the row back (a skip never burns the name, the caller decides to try again); a kind that throws rolls the whole call back with its rows.
     * With `atomic`, an item that is not given (and is not a repeat) throws {@see RewardNotGiven} and nothing of the call stays. Without it a refused
     * item (bad data: a skip) leaves the others given, but a kind that THROWS (a programming or database error) takes the whole call back, `atomic` or not.
     * A repeat waits on the unique index while the first writer of the same name has not committed or rolled back, and then sees its answer
     * (a duplicate if it committed, a free name, so it gives, if it rolled back).
     *
     * @param  iterable<RewardItem>  $items
     */
    public function give(string $surface, int|User $user, iterable $items, RewardContext $ctx): RewardResult
    {
        RewardSurfaces::assertName($surface);
        // the engine pays only on a surface somebody declared: a name nobody registered is a typo or a feature that forgot to (fail-closed: it used to pay,
        // with nothing to say which kinds that surface never carries, so a surface the owner decided has no coins would have paid them)
        if (! app(RewardSurfaces::class)->has($surface)) {
            throw new \InvalidArgumentException("reward surface not registered: {$surface} (the feature that pays on it declares it with RewardSurfaces::register)");
        }
        // the characters the wallet accepts in an idempotency key (the coins kind hands the name of the payment to it as it is)
        if ($ctx->key !== null && preg_match('/^[A-Za-z0-9:_.|-]{1,96}$/D', $ctx->key) !== 1) {
            throw new \InvalidArgumentException("the key of a payment is 1-96 characters of A-Z a-z 0-9 : _ . | -, got '{$ctx->key}'");
        }
        if ($ctx->key !== null && ! str_starts_with($ctx->key, $surface . ':')) {
            throw new \InvalidArgumentException("the key of a payment on '{$surface}' starts with '{$surface}:', got '{$ctx->key}'");
        }
        $ctx = $ctx->withSurface($surface);
        $userId = $user instanceof User ? (int) $user->id : $user;
        $items = is_array($items) ? array_values($items) : iterator_to_array($items, false);
        $outcomes = [];
        $rate = $this->ledger->currentRate();

        // no `return` inside this closure: a return from DB::transaction commits. A refusal throws, and the transaction takes every row back.
        DB::transaction(function () use ($surface, $userId, $items, $ctx, $rate, &$outcomes) {
            foreach ($items as $n => $item) {
                $outcome = $this->giveOne($surface, $userId, $item, $n, $ctx, $rate);
                if ($ctx->atomic && ! $outcome->isGranted() && $outcome->reason() !== SkipReason::Duplicate) {
                    throw new RewardNotGiven($item, $outcome->reason());
                }
                $outcomes[$n] = $outcome;
            }
        });

        return new RewardResult($outcomes, $items);
    }

    private function giveOne(string $surface, int $userId, RewardItem $item, int $n, RewardContext $ctx, ?string $rate = null): GrantOutcome
    {
        $kind = $this->kinds->for($item->kind);
        if (! $this->kinds->offers($kind, $surface)) {
            Log::error("Rewards: the '{$item->kind}' kind is not offered on the '{$surface}' surface, the reward was not given", ['user_id' => $userId, 'target' => $item->target, 'key' => $ctx->key]);

            return GrantOutcome::skipped(SkipReason::FeatureClosed);
        }
        if (! $kind->available()) {
            Log::error("Rewards: no feature serves the '{$item->kind}' kind here, the reward was not given", ['user_id' => $userId, 'target' => $item->target, 'key' => $ctx->key, 'surface' => $surface]);

            return GrantOutcome::skipped(SkipReason::FeatureClosed);
        }
        $days = self::daysFor($kind, $item->days);
        if ($days !== null && $days < 0) {
            return GrantOutcome::skipped(SkipReason::NoDuration);
        }

        $key = $ctx->key === null ? null : $ctx->key . ($item->rowId !== null ? '|' . $item->rowId : ':' . $n);
        $spec = $this->spec($item->kind, $item->target, $days);
        $cost = $kind instanceof CostedKind ? max(0, $kind->costCoins($spec)) : 0;
        $id = $this->ledger->claim($surface, $item->kind, $userId, $item->target, $days, $key, $ctx->value(), array_filter([
            'sender' => $ctx->sender, 'message' => $ctx->message, 'image' => $ctx->image, 'pack' => $ctx->pack,
        ], fn ($v) => $v !== null && $v !== 'shop'), $cost, $rate);
        if ($id === null) {
            return GrantOutcome::skipped(SkipReason::Duplicate);
        }

        $outcome = $kind->grant($userId, $spec, $key === null ? $ctx : new KeyedOrigin($ctx, $key));
        if (! $outcome->isGranted()) {
            $this->ledger->release($id);
            if ($key !== null) {
                $reason = $outcome->reason()?->value;
                // the winner got nothing: a client at LOG_LEVEL=error must have the line that tells the support why
                Log::error("Rewards: '{$item->kind}' was not given on the '{$surface}' surface ({$reason})", ['user_id' => $userId, 'target' => $item->target, 'key' => $key]);
            }
        }

        return $outcome;
    }

    /**
     * Pay one item as the first features asked for it. `$key` names THIS payment (the paying feature's own claim): a kind that can pay once per
     * name does, so the wallet credits the coins of one key once however many times it is asked; the other kinds pay as asked and rely on the
     * caller's claim. Without a key nothing is deduplicated here. A kind that has no days of its own (`days => false`, see
     * {@see RewardKind::selectable}) is handed none, whatever day count the payer's row still holds: it is given with its item's own duration.
     * This writes no ledger row; {@see give()} is the one that does.
     */
    public function grant(string $surface, int|User $user, string $kind, int|string $target, ?int $days, GrantOrigin $origin, ?string $key = null): GrantOutcome
    {
        $k = $this->kinds->for($kind);
        if (! $this->kinds->offers($k, $surface)) {
            Log::error("Rewards: the '{$kind}' kind is not offered on the '{$surface}' surface, the reward was not given", ['target' => $target, 'origin' => $origin->value()]);

            return GrantOutcome::skipped(SkipReason::FeatureClosed);
        }
        $days = self::daysFor($k, $days);
        if ($days !== null && $days < 0) {
            // not the item's own duration: for a badge that is for ever
            return GrantOutcome::skipped(SkipReason::NoDuration);
        }

        return $k->grant($user instanceof User ? (int) $user->id : $user, $this->spec($kind, $target, $days), $key === null ? $origin : new KeyedOrigin($origin, $key));
    }

    /** take back what a kind gave under an origin; a kind that cannot be taken back answers "cannot revoke" */
    public function revoke(string $kind, int|User $user, int|string|null $target, GrantOrigin $origin): RevokeOutcome
    {
        $k = $this->kinds->for($kind);
        if (! $k instanceof RevocableKind) {
            return RevokeOutcome::cannotRevoke("the '{$kind}' kind cannot be taken back");
        }
        $userId = $user instanceof User ? (int) $user->id : $user;
        $outcome = $k->revoke($userId, $target, $origin);
        if ($outcome->isRevoked()) {
            $this->ledger->markRevoked($userId, $origin->value(), $kind, $target);
        }

        return $outcome;
    }

    /** @return array{name:?string,image:?string}|null */
    public function label(string $kind, int|string $target, ?string $lang = null): ?array
    {
        $k = $this->kinds->for($kind);
        $labels = $lang !== null && $k instanceof LocalizedRewardKind ? $k->labelsIn([$target], $lang) : $k->labels([$target]);

        return $labels[$target] ?? null;
    }

    private function spec(string $kind, int|string $target, ?int $days): RewardSpec
    {
        return new RewardSpec($kind, $target, $days !== null && $days > 0 ? RewardDuration::days($days) : RewardDuration::productDefault());
    }

    /** does a prize of the kind with this picker last some days the admin gives: yes, unless the picker says `days => false` (only false itself says so) */
    private static function hasDays(?array $picker): bool
    {
        return ($picker['days'] ?? true) !== false;
    }

    /** the day count a kind is asked or handed: the payer's, or none for a kind that has no days of its own */
    private static function daysFor(RewardKind $kind, ?int $days): ?int
    {
        return self::hasDays($kind->selectable()) ? $days : null;
    }
}
