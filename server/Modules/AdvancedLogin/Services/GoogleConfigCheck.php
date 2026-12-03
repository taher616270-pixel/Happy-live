<?php

namespace Modules\AdvancedLogin\Services;

use App\Helpers\Common;
use App\Services\AppFeatureService;
use App\Support\AuthConfigCheck;

/**
 * The google row of appgo:auth-check: is the audience (google_client_id) there? It reads exactly what the code reads and returns key
 * names and a status only, never a value.
 */
final class GoogleConfigCheck
{
    /** @return array{provider: string, status: string, keys: list<string>, note: string} */
    public static function row(): array
    {
        if (! AppFeatureService::isEnable('advanced_login')) {
            return ['provider' => 'google', 'status' => AuthConfigCheck::OFF, 'keys' => ['app_features.advanced_login'], 'note' => 'google sign-in is switched off'];
        }

        $ok = AuthConfigCheck::filled(Common::whiteLabel('google_client_id', 'app.google_client_id'));

        return [
            'provider' => 'google',
            'status' => $ok ? AuthConfigCheck::OK : AuthConfigCheck::MISSING,
            'keys' => $ok ? [] : ['google_client_id'],
            'note' => $ok ? '' : 'sign-in is refused with "google sign-in is not configured"',
        ];
    }
}
