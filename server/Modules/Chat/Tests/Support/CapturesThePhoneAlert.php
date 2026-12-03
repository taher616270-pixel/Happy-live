<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Support;

use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The phone alert the way Firebase is given it: the real provider and the real service behind it, only the call to Google is
 * faked. What a test reads back is the `data` of the message the phone is handed (every value a string), which is what the app
 * has when the person taps the alert.
 */
trait CapturesThePhoneAlert
{
    /** The alerts of $slug (a feature whose manifest is in Modules/$module) go out through Firebase. */
    protected function alertsThroughFirebase(string $module, string $slug): void
    {
        NotificationTemplates::plantBase();
        $manifest = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
        [$defs] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], $slug);
        NotificationTemplates::plant($defs, $slug);
        (new SettingsService())->set(PushProviders::SETTING, 'firebase');
        config(['app.projectName' => 'alert-wire-test']);
        Cache::put('firebase_google_access_token', 'token', 3500);
        Http::fake(['https://fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
    }

    /** @return list<array<string,string>> the `data` of each message given to Firebase one token at a time */
    protected function dataGivenToFirebase(): array
    {
        $out = [];
        foreach (Http::recorded() as [$request]) {
            $out[] = $request->data()['message']['data'];
        }

        return $out;
    }
}
