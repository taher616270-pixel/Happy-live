<?php

namespace Tests\Concerns;

use App\Services\SettingsService;
use App\Support\FirebaseServiceAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A test database cloned from a configured install carries
 * settings.firebase_service_account_json. Any path that sends a push
 * (a notification dispatch -> Common::send_firebase_notification ->
 * getGoogleAccessToken) then builds a Google_Client from it and calls
 * oauth2.googleapis.com through Guzzle directly, which Http::preventStrayRequests()
 * does not see: with a stored key the test needs the network and the production
 * Google, without one it is silent. Call this after any Cache::flush() and
 * inside a transaction (DatabaseTransactions) so the delete is rolled back.
 */
trait WithoutFcmCredentials
{
    protected function withoutFcmCredentials(): void
    {
        DB::table('settings')->where('key', FirebaseServiceAccount::SETTING_KEY)->delete();
        SettingsService::forgetSettingCaches(FirebaseServiceAccount::SETTING_KEY);
        Cache::forget('firebase_google_access_token');
    }
}
