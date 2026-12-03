<?php

namespace Tests\Feature\Bans;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * A custom ban forbids one action. It must not act as a full account ban
 * at login (AuthService::rule) or at app-check (VersionController, which signs
 * the app out when is_auth is false). A full ban still does both.
 */
class CustomBanKeepsTheAccountSignedInTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private const PASSWORD = 'qa-secret-123';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    private function user()
    {
        return $this->appUser([
            'password' => self::PASSWORD,
            'status' => 1,
        ]);
    }

    private function appCheckIsAuth($user): bool
    {
        $token = $user->createToken('api_token')->plainTextToken;

        return (bool) $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/config/app-check', ['OS' => 'Android'])
            ->assertOk()
            ->json('is_auth');
    }

    public function test_a_one_hour_custom_ban_does_not_sign_the_app_out(): void
    {
        $user = $this->user();
        $this->applyPanelBan($user, ['duration' => '1h', 'restrictions' => [$this->testRestriction()]]);

        $this->assertTrue($this->appCheckIsAuth($user), 'app-check signed a custom-banned user out');
    }
}
