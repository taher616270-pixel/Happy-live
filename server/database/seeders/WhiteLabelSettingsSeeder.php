<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * White-label settings seeder.
 *
 * Seeds every per-app IDENTITY / endpoint / storage key as an EMPTY row so the
 * admin panel (Brand and Third-party settings tabs) can edit them and the
 * Common::whiteLabel() reads resolve DB-first. Values are intentionally blank:
 *
 *   - A FRESH CLONE runs this seeder and gets zero base-deployment values; it fills the
 *     rows from the admin page (or sets the per-app .env fallbacks).
 *   - The base deployment keeps working unchanged: every consumer falls back to its existing
 *     env/config when the row is empty, so seeding blanks changes nothing live.
 *
 * Uses firstOrCreate (NOT updateOrCreate) so re-running NEVER overwrites a value
 * an admin already entered in the panel.
 */
class WhiteLabelSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $keys = [
            // Identity
            'app_origin_name'            => 'App origin name (per-app identity)',

            // Firebase / FCM
            'firebase_project_name'      => 'Firebase project id (FCM v1 send)',
            'firebase_database_uri'      => 'Firebase Realtime Database URI',
            'notification_default_image' => 'Default push notification image (falls back to app logo)',

            // Firebase web keys (Identity Toolkit); the keys of a sign-in method are seeded by its own add-on
            'firebase_web_api_key'        => 'Firebase Web API key (Identity Toolkit / phone auth)',
            'firebase_auth_domain'        => 'Firebase auth domain (project.firebaseapp.com)',

            // Firebase App identity (Crashlytics / Auth / Firestore) — per-platform
            // client config served by /firebase-config so a clone configures its
            // own Firebase from the panel (no google-services.json / plist edit).
            'firebase_app_android_api_key'    => 'Firebase Android app API key',
            'firebase_app_android_app_id'     => 'Firebase Android app id (1:NNN:android:xxx)',
            'firebase_app_android_sender_id'  => 'Firebase Android messaging sender id (project number)',
            'firebase_app_android_project_id' => 'Firebase Android project id',
            'firebase_app_android_bucket'     => 'Firebase Android storage bucket',
            'firebase_app_ios_api_key'        => 'Firebase iOS app API key',
            'firebase_app_ios_app_id'         => 'Firebase iOS app id (1:NNN:ios:xxx)',
            'firebase_app_ios_sender_id'      => 'Firebase iOS messaging sender id (project number)',
            'firebase_app_ios_project_id'     => 'Firebase iOS project id',
            'firebase_app_ios_bucket'         => 'Firebase iOS storage bucket',

            // Realtime
            'pusher_app_id'              => 'Pusher Channels app id',
            'pusher_key'                 => 'Pusher Channels app key (public, given to the app)',
            'pusher_secret'              => 'Pusher Channels app secret (server only)',
            'pusher_cluster'             => 'Pusher Channels cluster (e.g. eu)',
            'pusher_encryption_master_key' => 'Pusher Channels end-to-end encryption master key (32 random bytes, base64; server only)',

            // Storage (GCS) — SA JSON kept in the DB
        ];

        foreach ($keys as $key => $description) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['value' => '']
            );
        }
    }
}
