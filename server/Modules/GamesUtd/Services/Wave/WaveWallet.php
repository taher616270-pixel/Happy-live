<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Services\Wave;

use Modules\GamesUtd\Support\Wave\WaveSession;

/**
 * The wallet side of the second studio: the bet (type 1), the win (type 2), their limits and the record of every
 * call. WaveWalletService implements it.
 */
interface WaveWallet
{
    /**
     * @param mixed $betAmount and $type as they came in the body: this is where they are checked and refused
     * @param string|null $ip the address the call came from, written on the line of the call
     */
    public function submit(WaveSession $session, mixed $betAmount, mixed $type, ?string $ip = null): WaveFlowResult;

    /** Records a call that was turned away before the wallet. Nothing moves. */
    public function turnedAway(WaveSession $session, string $reason, ?string $ip): void;
}
