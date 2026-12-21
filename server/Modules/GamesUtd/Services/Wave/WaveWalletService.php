<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Services\Wave;

use Modules\GamesUtd\Services\Studio\StudioWallet;
use Modules\GamesUtd\Support\Studios\StudioNumbers;
use Modules\GamesUtd\Support\Wave\WaveSession;
use Modules\GamesUtd\Support\Wave\WaveSettings;

/**
 * The second studio's wallet: StudioWallet with this studio's number (2 when none is saved) and the limits saved on
 * its card.
 *
 * When a win passes the studio's blocking limit, this class puts the studio in FULL HOLD: every new win is held and
 * play goes on, until an admin lifts it (Games > Held studio wins). It happens after the call's transaction, so a
 * rollback does not undo it.
 */
final class WaveWalletService implements WaveWallet
{
    public function __construct(private readonly StudioWallet $wallet)
    {
    }

    public function submit(WaveSession $session, mixed $betAmount, mixed $type, ?string $ip = null): WaveFlowResult
    {
        $studio = $this->studio();
        $out = $this->wallet->submit($studio, $session->userId, $session->id, $betAmount, $type, WaveSettings::walletCaps(), $ip);

        if ($out->block !== null && WaveSettings::putInFullHold($out->block)) {
            $this->wallet->announceBlock($studio, $out->block);
        }

        return new WaveFlowResult($out->ok, $out->reason, $out->balance);
    }

    public function turnedAway(WaveSession $session, string $reason, ?string $ip): void
    {
        $this->wallet->refusedAtTheDoor($this->studio(), $session->userId, $session->id, $reason, $ip);
    }

    private function studio(): int
    {
        return StudioNumbers::number(WaveSettings::CODE) ?? 2;
    }
}
