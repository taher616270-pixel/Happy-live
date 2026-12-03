<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * app-check answers `join_timeline` (bool): the panel switch (Settings > App Updates) that opens the release app's [JOIN_TT] log.
 * Off by default (no row), and the stored switch reaches the answer.
 */
final class AppCheckCarriesTheJoinTimelineSwitchTest extends TestCase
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

    private function check(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk();
    }

    private function store(string $value): void
    {
        Setting::updateOrCreate(['key' => 'join_timeline'], ['value' => $value]);
        Cache::forget('all_settings');
    }

    public function test_it_is_false_until_the_admin_turns_it_on(): void
    {
        Setting::where('key', 'join_timeline')->delete();
        Cache::forget('all_settings');

        $this->assertSame(false, $this->check()->json('join_timeline'));
    }

    public function test_a_forged_stored_value_is_false(): void
    {
        foreach (['abc', '2', 'true', ' 1', ''] as $forged) {
            $this->store($forged);
            $this->assertSame(false, $this->check()->json('join_timeline'), "stored '{$forged}' must answer false");
        }
    }

    public function test_the_switch_reaches_the_answer_both_ways(): void
    {
        $this->store('1');
        $this->assertSame(true, $this->check()->json('join_timeline'));

        $this->store('0');
        $this->assertSame(false, $this->check()->json('join_timeline'));
    }
}
