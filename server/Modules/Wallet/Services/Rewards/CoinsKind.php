<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Rewards;

use App\Rewards\Contracts\CostedKind;
use App\Rewards\KeyedOrigin;
use App\Rewards\RewardContext;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureCalls;

/**
 * Coins, a reward kind of the WALLET (registered from its provider): paid through its own `wallet.credit_coins` call, so every coin a reward gives is a
 * ledger line, a free mint (`mint_free`) of the class and counterparty the feature that owns the reason declared in its slot. Coins are offered at every surface EXCEPT the ones that declare `excludes: ['coins']` (`RewardSurfaces`, checked by `RewardKinds::offers`): the owner decision of 10-08 is that the admin package, the agency positions and the country and region rewards carry no coins, and each of those surfaces says so itself, so this kind names none of them. The surface says the reason the wallet logs it under (`RewardSurfaces` coinReason, else the origin).
 */
final class CoinsKind implements CostedKind
{
    /** the largest prize in one grant: the same ceiling as one wallet.credit_coins call (9e15, the big-number standard), so a prize is never refused below what a balance holds */
    public const MAX = \Modules\Wallet\Services\Ledger\LedgerKey::MAX_COINS_PER_CALL;

    public function key(): string
    {
        return 'coins';
    }

    public function label(): string
    {
        return (string) __('wallet::wallet.reward_kind_coins');
    }

    public function available(): bool
    {
        return FeatureCalls::has('wallet.credit_coins');
    }

    public function offeredAt(string $surface): bool
    {
        return true;
    }

    public function isAmount(): bool
    {
        return true;
    }

    public function selectable(): ?array
    {
        return null;
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        if (! $this->available()) {
            return SkipReason::FeatureClosed;
        }

        return self::amount($spec->target) === null ? SkipReason::NotPositive : null;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        if (($skip = $this->check($spec)) !== null) {
            return GrantOutcome::skipped($skip);
        }

        // the key names this payment (the paying feature's claim): the wallet credits nothing the second time it sees one. The wallet answers the
        // balance that resulted; no answer (null) is not a credit, so it is not a grant
        $key = $origin instanceof KeyedOrigin ? $origin->key() : null;
        $reason = (RewardContext::of($origin) ?? null)?->coinReason() ?? $origin->value();
        $balance = FeatureCalls::call('wallet.credit_coins', null, $userId, self::amount($spec->target), $reason, $key);

        return $balance === null ? GrantOutcome::skipped(SkipReason::FeatureClosed) : GrantOutcome::granted();
    }

    /** a coin prize costs its amount */
    public function costCoins(RewardSpec $spec): int
    {
        return self::amount($spec->target) ?? 0;
    }

    /** a prize of coins has the coin for its picture (the admin's coin image), on every page that lists a prize: not an empty picture the app draws as a gift */
    public function labels(array $targets): array
    {
        $out = [];
        foreach ($targets as $t) {
            $out[$t] = ['name' => number_format((int) $t) . ' ' . __('wallet::wallet.reward_kind_coins'), 'image' => \Modules\Wallet\Support\CoinImageMirror::path()];
        }

        return $out;
    }

    /**
     * A whole positive number up to {@see MAX}, or null. A digit string longer than an integer is refused here: cast to int it would
     * saturate at PHP_INT_MAX and credit that many coins.
     */
    private static function amount(mixed $target): ?int
    {
        if (is_int($target)) {
            return $target > 0 && $target <= self::MAX ? $target : null;
        }
        if (! is_string($target) || ! preg_match('/^\d{1,13}(\.0+)?$/D', $target)) {
            return null;
        }
        $amount = (int) $target;

        return $amount > 0 && $amount <= self::MAX ? $amount : null;
    }
}
