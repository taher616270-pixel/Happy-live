<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * app-check answers `support` = {email, phone, whatsapp}: the same three ContactInfo::all() gives the ban answer. A stored value that
 * ContactInfo::valid refuses (the shape `a?bcc=x@y.com` that turns a mailto: link into a hidden recipient) is answered as null.
 */
final class AppCheckCarriesTheContactInfoTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\IsolatesAppSettingsFile;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->backupAppSettingsFiles(json_encode(['android_current_version' => 40, 'android_min_version' => 1]));
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** @param array<string, string> $rows */
    private function store(array $rows): void
    {
        foreach ($rows as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('all_settings');
    }

    private function check(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk();
    }

    public function test_the_three_ways_to_reach_support_are_in_the_answer(): void
    {
        $this->store(['support_email' => 'help@example.com', 'support_phone' => '+20 100 123 4567', 'support_whatsapp' => '+201001234567']);

        $this->assertSame(
            ['email' => 'help@example.com', 'phone' => '+20 100 123 4567', 'whatsapp' => '+201001234567'],
            $this->check()->json('support'),
        );
    }

    public function test_a_value_the_validator_refuses_is_not_answered_and_a_blank_is_null(): void
    {
        $this->store(['support_email' => 'a?bcc=x@y.com', 'support_phone' => 'call me', 'support_whatsapp' => '']);

        $this->assertSame(['email' => null, 'phone' => null, 'whatsapp' => null], $this->check()->json('support'));
    }
}
