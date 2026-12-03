<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#556: appgo:auth-check must expose a missing
 * sign-in setting at deploy time (exit code != 0), the way two clients
 * only found out from a user ("google sign-in is not configured").
 *
 * The states are built as the install holds them: rows in `settings` (what the
 * panel writes) with the env fallback emptied, and the command is run through
 * artisan so the exit code and the printed text are the real ones.
 */
class AuthConfigCheckCommandTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRET = 'SECRET-DO-NOT-PRINT-9f3a';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('settings')) {
            $this->fail('these tests need the MySQL `settings` table: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).');
        }

        config([
            'app.google_client_id' => '',
            'loginhuawei.client_id' => '',
            'apple.apple_client_id' => '',
        ]);

        foreach (['google_client_id', 'apple_client_id', 'huawei_client_id', 'phone_otp_provider', 'twilio_account_sid',
            'twilio_auth_token', 'twilio_from_number', 'whatsapp_phone_number_id', 'whatsapp_access_token', 'whatsapp_template_name', 'firebase_phone_auth_enabled', 'firebase_app_android_api_key',
            'firebase_web_api_key', 'firebase_app_ios_api_key'] as $key) {
            $this->setRow($key, null);
        }
    }

    /** null removes the row, anything else writes it; the observer flushes the cache either way. */
    private function setRow(string $key, ?string $value): void
    {
        $row = Setting::where('key', $key)->first();
        if ($value === null) {
            $row?->delete();

            return;
        }
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** @return array{0: int, 1: string} */
    private function check(array $options = []): array
    {
        $code = Artisan::call('appgo:auth-check', $options);

        return [$code, Artisan::output()];
    }

    public function test_an_empty_google_client_id_fails_the_check_and_names_the_key(): void
    {
        [$code, $out] = $this->check();

        $this->assertSame(1, $code, $out);
        $this->assertMatchesRegularExpression('/google\s+MISSING\s+keys: google_client_id/', $out);
        $this->assertStringContainsString('AUTH CONFIG BROKEN', $out);
    }

}
