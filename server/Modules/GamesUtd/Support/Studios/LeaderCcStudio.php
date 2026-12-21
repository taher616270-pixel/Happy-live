<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Studios;

use Modules\GamesUtd\Services\GameProviderSettingService;

/** The first studio. Its switch is the provider row's own (`game_provider_settings.is_active`, with a key saved). */
final class LeaderCcStudio implements Studio
{
    public const CODE = 'utd';

    public function code(): string
    {
        return self::CODE;
    }

    public function number(): ?int
    {
        // A first studio that is on but has no number gets it the first time it is asked.
        return StudioNumbers::number(self::CODE) ?? ($this->isOpen() ? StudioNumbers::activate(self::CODE) : null);
    }

    public function isOpen(): bool
    {
        $row = GameProviderSettingService::getByCode(self::CODE);

        return $row !== null && (bool) $row->is_active && ! empty($row->app_key);
    }

    public function launchMode(): string
    {
        return 'link';
    }
}
