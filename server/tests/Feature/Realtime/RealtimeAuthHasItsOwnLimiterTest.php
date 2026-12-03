<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Models\Language;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * POST api/broadcasting/auth and user-auth are counted by their own limiter (realtime-auth), not by the general 'api' one: an app that spent its
 * API budget still opens its socket (the 11:50 incident: both answered 429 and the phone reported "Expected auth and user_data"). When the
 * realtime limiter itself runs out, the answer is an explicit 429 with a body and a retry hint.
 */
final class RealtimeAuthHasItsOwnLimiterTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            (new SettingsService())->set($row, '');
        }
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'qa-key',
            'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1',
            'broadcasting.connections.pusher.cluster' => 'eu',
        ]);
        app(BroadcastManager::class)->purge('pusher');
    }

    private function userAuth(string $token, array $body, array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)->withHeaders($headers)->postJson('/api/broadcasting/user-auth', $body);
    }

    /** a database no test has touched holds no languages: the two the sentence exists in, English the default (rolled back with the test) */
    private function twoLanguages(): void
    {
        DB::table('languages')->delete();
        foreach ([['en', 'LTR', 1], ['ar', 'RTL', 0]] as [$code, $direction, $default]) {
            DB::table('languages')->insert([
                'code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => $direction,
                'is_enabled' => 1, 'is_default' => $default, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    private function authed(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_spending_the_api_budget_does_not_close_the_realtime_sign_in(): void
    {
        $token = $this->appUser(['status' => 1, 'name' => 'Sara Test'])->createToken('api_token')->plainTextToken;

        $refused = 0;
        for ($i = 0; $i < 100; $i++) {
            $refused += $this->authed($token)->getJson('/api/notifications/settings')->getStatusCode() === 429 ? 1 : 0;
        }
        $this->assertGreaterThan(0, $refused, 'the general api counter is spent (otherwise this test proves nothing)');

        $res = $this->userAuth($token, ['socket_id' => '123.456'])->assertOk();
        $this->assertIsString($res->json('auth'));
        $this->assertIsString($res->json('user_data'));
    }

    public function test_the_realtime_limiter_refuses_with_an_explicit_body(): void
    {
        $token = $this->appUser(['status' => 1])->createToken('api_token')->plainTextToken;

        for ($i = 0; $i < 120; $i++) {
            $this->userAuth($token, ['socket_id' => 'bad'])->assertStatus(403);
        }
        $res = $this->userAuth($token, ['socket_id' => 'bad'])->assertStatus(429);
        $this->assertSame('rate_limited', $res->json('error'));
        $this->assertIsInt($res->json('retry_after'));
        $this->assertNotEmpty($res->headers->get('Retry-After'));
    }

    public function test_the_refusal_is_worded_in_the_language_the_request_asked_for(): void
    {
        $this->twoLanguages();
        $token = $this->appUser(['status' => 1])->createToken('api_token')->plainTextToken;

        for ($i = 0; $i < 120; $i++) {
            $this->userAuth($token, ['socket_id' => 'bad'])->assertStatus(403);
        }

        // the limiter answers before Localization has run, so it reads the language off the request itself: the header, then Accept-Language, then the default
        $ask = function (array $headers) use ($token) {
            $this->flushHeaders(); // a header given to the client for one request stays on it for the next

            return $this->userAuth($token, ['socket_id' => 'bad'], $headers)->assertStatus(429);
        };
        $byHeader = $ask(['X-localization' => 'ar']);
        $byAccept = $ask(['Accept-Language' => 'ar-EG,ar;q=0.9,en;q=0.5']);
        $default = $ask([]);
        $disabled = $ask(['X-localization' => 'fr']);

        $arabic = __('Too many attempts. Please try again later.', [], 'ar');
        $english = __('Too many attempts. Please try again later.', [], 'en');
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $arabic, 'the Arabic sentence exists (otherwise this test proves nothing)');
        $this->assertNotSame($english, $arabic);
        $this->assertSame($arabic, $byHeader->json('message'));
        $this->assertSame($arabic, $byAccept->json('message'));
        $this->assertSame($english, $default->json('message'));
        $this->assertSame($english, $disabled->json('message'), 'a language that is not enabled is the default language, not an error');

        foreach ([$byHeader, $byAccept, $default, $disabled] as $refused) {
            $this->assertSame('rate_limited', $refused->json('error'));
            $this->assertIsInt($refused->json('retry_after'));
            $this->assertNotEmpty($refused->headers->get('Retry-After'));
        }
    }
}
