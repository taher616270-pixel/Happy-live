<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Studios;

use App\Services\AppFeatureService;
use Illuminate\Support\Facades\Cache;
use Modules\GamesUtd\Support\Wave\WaveSettings;
use Modules\GamesUtd\Support\Wave\WaveSourceGuard;

/**
 * The second studio. It is open when its switch is on, the key of its environment is saved, a source check is set
 * (WaveSourceGuard) and the games switch is open.
 *
 * The state is cached for StudioNumbers::STATE_SECONDS, because every call of the provider asks it; a change clears
 * the cache at once.
 */
final class WaveStudio implements Studio
{
    public function code(): string
    {
        return WaveSettings::CODE;
    }

    public function number(): ?int
    {
        return StudioNumbers::number(WaveSettings::CODE);
    }

    public function isOpen(): bool
    {
        return $this->isSwitchedOn() && self::state()['source'];
    }

    /** The switch, the key and the games switch, without the source check: the gate uses it to tell the admin why. */
    public function isSwitchedOn(): bool
    {
        return self::state()['on'] && AppFeatureService::isEnable('games');
    }

    /** @return array{on:bool,source:bool} */
    private static function state(): array
    {
        return Cache::remember(
            StudioNumbers::stateKey(WaveSettings::CODE),
            StudioNumbers::STATE_SECONDS,
            fn (): array => [
                'on' => StudioNumbers::enabled(WaveSettings::CODE) && WaveSettings::activeAppKey() !== null,
                'source' => WaveSourceGuard::isSet(),
            ],
        );
    }

    public function launchMode(): string
    {
        return 'token';
    }
}
