<?php

namespace Modules\GamesUtd\Observers;

use Modules\GamesUtd\Entities\GameProviderSetting;
use Illuminate\Support\Facades\Cache;

class GameProviderSettingObserver
{
    /** Clears the cached provider row (Common::getByCode) on every write to it, whichever code writes it. */
    public function saved(GameProviderSetting $setting): void
    {
        $this->forget($setting);
    }

    public function deleted(GameProviderSetting $setting): void
    {
        $this->forget($setting);
    }

    private function forget(GameProviderSetting $setting): void
    {
        // Both the new and the old code, so a renamed code leaves no stale entry.
        Cache::forget('game_provider_' . $setting->provider_code);

        $original = $setting->getOriginal('provider_code');
        if ($original && $original !== $setting->provider_code) {
            Cache::forget('game_provider_' . $original);
        }
    }
}
