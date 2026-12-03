<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services\Social;

use App\Services\AppFeatureService;
use App\Support\AuthConfigCheck;

/** The row of appgo:auth-check of a social add-on: are both values there? It fails only when the caller says this client ships the platform. Key names and a status only, never a value. */
final class SocialConfigCheck
{
    /** @param  list<string>  $require */
    public static function row(SocialProvider $provider, array $require = []): array
    {
        $type = $provider->type();
        if (! AppFeatureService::isEnable($provider->feature())) {
            return ['provider' => $type, 'status' => AuthConfigCheck::OFF, 'keys' => ['app_features.' . $provider->feature()], 'note' => $type . ' sign-in is switched off'];
        }

        return AuthConfigCheck::keyed($type, $provider->settingKeys(), fn () => $provider->configured() ? 'set' : '', in_array($type, $require, true));
    }
}
