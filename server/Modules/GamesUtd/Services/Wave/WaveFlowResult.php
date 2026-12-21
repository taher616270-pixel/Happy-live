<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Services\Wave;

/** The wallet's answer for one `submitFlow` call; the controller turns `reason` into the provider's status. */
final class WaveFlowResult
{
    public const OK = 'ok';
    public const HELD = 'held';
    public const DUPLICATE = 'duplicate';
    public const INVALID_AMOUNT = 'invalid_amount';
    public const INVALID_TYPE = 'invalid_type';
    public const INSUFFICIENT = 'insufficient';
    public const WIN_WITHOUT_BET = 'win_without_bet';
    public const RATE_LIMITED = 'rate_limited';
    public const USER_MISSING = 'user_missing';

    public function __construct(
        /** true = a success for the provider; a held win is one. */
        public readonly bool $ok,
        public readonly string $reason,
        /** The balance after the call, or the current one on a refusal. */
        public readonly int $balance,
    ) {
    }
}
