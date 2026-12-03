<?php

namespace Tests\Feature\Bans;

use App\Models\Ban;
use App\Services\BanGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * A banned user got HTTP 501 with a bare message on every call,
 * which the app has no branch for, so the profile tab showed "Something went
 * wrong". Every ban refusal is now ONE shape: HTTP 403 + code `user_banned` +
 * a `ban` object (reason, type, banned_at, expires_at, support), and a ban that
 * is lifted or over stops blocking at once.
 */
class BannedUserApiShapeTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    /** One token per user: a second one would be a second device (505). */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    private function call_my_data($user, string $locale = 'en')
    {
        $token = $this->tokens[$user->id] ??= $user->createToken('api_token')->plainTextToken;

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-localization' => $locale])
            ->getJson('/api/my-data');
    }

    public function test_an_expired_ban_does_not_block(): void
    {
        $user = $this->appUser();
        Ban::create([
            'uid' => $user->uid ?? $user->uid, 'user_id' => $user->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 1,
            'description_en' => 'old', 'description_ar' => 'قديم',
            'created_at' => now()->subHours(3), 'expires_at' => now()->subHours(2),
        ]);

        $this->call_my_data($user)->assertOk();
    }

    public function test_a_device_ban_blocks_a_user_on_that_phone_with_the_device_scope(): void
    {
        $user = $this->appUser();
        Ban::create([
            'uid' => 'someone-else', 'user_id' => $user->id, 'type' => 'device', 'user_type' => 0, 'device_number' => 'dev-xyz',
            'duration' => 24, 'description_en' => 'phone', 'description_ar' => 'phone',
        ]);
        Cache::flush();
        $token = $user->createToken('api_token')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-Device-Token' => 'dev-xyz'])
            ->getJson('/api/my-data')
            ->assertStatus(403)
            ->assertJsonPath('code', 'user_banned')
            ->assertJsonPath('ban.scope', 'device');
    }
}
