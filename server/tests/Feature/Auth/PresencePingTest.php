<?php

namespace Tests\Feature\Auth;

use App\helper\UserDataHelper;
use App\Helpers\Common;
use App\Models\Setting;
use App\Models\User;
use App\Support\OnlineNow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The app's heartbeat: it keeps a person "online now" for a short window, and after it the person is "last seen ...". */
class PresencePingTest extends TestCase
{
    use DatabaseTransactions;

    private function headers(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken];
    }

    private function setWindow(?string $value): void
    {
        Common::withGuardedKeyWrite(fn () => Setting::updateOrCreate(['key' => OnlineNow::WINDOW_SETTING], ['value' => $value]));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_ping_marks_the_person_online_now_and_tells_the_app_how_often_to_call(): void
    {
        Cache::flush();
        $user = User::factory()->create(['online' => 0, 'last_seen_at' => null]);
        Carbon::setTestNow('2026-11-01 10:00:00');

        $json = $this->postJson('api/auth/ping', [], $this->headers($user))->assertOk()->json();

        $this->assertSame(60, $json['data']['interval']);
        $this->assertSame(120, $json['data']['window_seconds']);
        $fresh = $user->fresh();
        $this->assertSame(1, (int) $fresh->online);
        $this->assertSame('2026-11-01 10:00:00', $fresh->last_seen_at);
        $this->assertSame(1, UserDataHelper::presence($fresh)['online']);
    }

    public function test_pings_keep_the_person_online_and_silence_ends_it_after_the_window(): void
    {
        Cache::flush();
        $user = User::factory()->create(['online' => 0, 'last_seen_at' => null]);
        $headers = $this->headers($user);
        Carbon::setTestNow('2026-11-01 10:00:00');
        $this->postJson('api/auth/ping', [], $headers)->assertOk();

        Carbon::setTestNow('2026-11-01 10:01:00');
        $this->postJson('api/auth/ping', [], $headers)->assertOk();
        $this->assertSame('2026-11-01 10:01:00', $user->fresh()->last_seen_at);

        Carbon::setTestNow('2026-11-01 10:02:59');
        $this->assertSame(1, UserDataHelper::presence($user->fresh())['online'], 'still inside the 2-minute window');

        Carbon::setTestNow('2026-11-01 10:03:01');
        $presence = UserDataHelper::presence($user->fresh());
        $this->assertSame(0, $presence['online'], 'two minutes of silence: not online now');
        $this->assertNotNull($presence['last_seen_at'], 'the last seen time stays');
        $this->assertFalse(OnlineNow::apply(User::query()->whereKey($user->id))->exists());
    }

    public function test_a_ping_inside_the_throttle_does_not_write_again(): void
    {
        Cache::flush();
        $user = User::factory()->create(['online' => 0, 'last_seen_at' => null]);
        $headers = $this->headers($user);
        Carbon::setTestNow('2026-11-01 10:00:00');
        $this->postJson('api/auth/ping', [], $headers)->assertOk();
        Carbon::setTestNow('2026-11-01 10:00:10');
        $this->postJson('api/auth/ping', [], $headers)->assertOk();

        $this->assertSame('2026-11-01 10:00:00', $user->fresh()->last_seen_at);
    }

    public function test_the_window_is_a_panel_setting_and_an_unusable_value_falls_back_to_two_minutes(): void
    {
        $this->setWindow('5');
        $this->assertSame(5, OnlineNow::windowMinutes());
        $this->assertSame(150, OnlineNow::pingEverySeconds());

        foreach (['', '0', '-3', '1.5', 'abc', '61'] as $bad) {
            $this->setWindow($bad);
            $this->assertSame(2, OnlineNow::windowMinutes(), 'value: ' . var_export($bad, true));
        }
    }

    public function test_a_wider_window_keeps_a_person_online_longer(): void
    {
        $this->setWindow('5');
        $user = User::factory()->create(['online' => 1, 'last_seen_at' => '2026-11-01 10:00:00']);

        Carbon::setTestNow('2026-11-01 10:04:30');
        $this->assertSame(1, UserDataHelper::presence($user->fresh())['online']);
        Carbon::setTestNow('2026-11-01 10:05:30');
        $this->assertSame(0, UserDataHelper::presence($user->fresh())['online']);
    }

    public function test_a_ping_without_a_signed_in_person_is_refused(): void
    {
        $this->postJson('api/auth/ping')->assertStatus(401);
    }
}
