<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\AppFeature;
use App\Models\Ban;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\LoginApple\Tests\Support\FakesAppleToken;
use Tests\TestCase;

/** Youssef round 3 on 2a65148f8: the new transaction around login, the restriction path, status 0, expired bans. */
final class YoussefLoginWaveRound3Test extends TestCase
{
    use DatabaseTransactions;
    use FakesAppleToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        config(['apple.apple_client_id' => 'com.example.ours', 'loginhuawei.client_id' => 'our-huawei-app']);
        DB::table('settings')->whereIn('key', ['apple_client_id', 'huawei_client_id'])->delete();
        foreach (['login_apple', 'login_huawei', 'advanced_login'] as $slug) {
            AppFeature::query()->updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
        }
        Cache::flush();
    }

    private function dev(?string $d = null): array
    {
        return ['X-Device-Token' => $d ?? 'dev-' . uniqid('', true)];
    }

    private function apple(string $sub, ?string $device = null)
    {
        $this->fakeAppleToken((object) ['sub' => $sub, 'aud' => 'com.example.ours', 'iss' => 'https://appleid.apple.com']);

        return $this->withHeaders($this->dev($device))->postJson('/api/auth/login', ['type' => 'apple', 'id_token' => 'tok']);
    }

    private function ban(array $over): void
    {
        Ban::create(array_merge(['user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x'], $over));
    }

    public function test_R3a_a_restriction_on_a_deleted_account_answers_the_ban_contract_and_keeps_it_deleted(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-r3a', 'status' => 1]);
        $this->ban(['uid' => $u->uid, 'user_id' => $u->id, 'type' => 'restriction', 'restriction' => 'chat']);
        $u->delete();
        $res = $this->apple('sub-r3a');
        fwrite(STDERR, "\n[R3a] " . $res->getStatusCode() . ' ' . substr($res->getContent(), 0, 160));
        $this->assertSame('user_banned', $res->json('code'));
        $this->assertNotNull(User::withTrashed()->find($u->id)->deleted_at);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $u->id)->count());
    }

    public function test_R3b_a_blocked_deleted_account_stays_deleted_and_gets_no_token(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-r3b', 'status' => 0]);
        $u->delete();
        $res = $this->apple('sub-r3b');
        $this->assertNotSame(200, $res->getStatusCode());
        $this->assertNotNull(User::withTrashed()->find($u->id)->deleted_at);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $u->id)->count());
    }

    public function test_R3c_a_blocked_LIVE_account_gets_no_token_row_after_the_refusal(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-r3c', 'status' => 0]);
        $res = $this->apple('sub-r3c');
        $this->assertNotSame(200, $res->getStatusCode());
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $u->id)->count(), 'a refused sign-in left a live token behind');
    }

    public function test_R3d_an_expired_ban_does_not_hold_the_deleted_account(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-r3d', 'status' => 1]);
        $this->ban(['uid' => $u->uid, 'user_id' => $u->id, 'type' => 'normal', 'expires_at' => now()->subHour()]);
        $u->delete();
        $this->assertSame(200, $this->apple('sub-r3d')->getStatusCode());
        $this->assertNull(User::withTrashed()->find($u->id)->deleted_at);
    }

    public function test_R3e_a_lifted_ban_does_not_hold_the_deleted_account(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-r3e', 'status' => 1]);
        $this->ban(['uid' => $u->uid, 'user_id' => $u->id, 'type' => 'normal', 'lifted_at' => now()->subMinute()]);
        $u->delete();
        $this->assertSame(200, $this->apple('sub-r3e')->getStatusCode());
    }

    public function test_R3f_a_new_apple_account_still_commits_with_its_token(): void
    {
        $res = $this->apple('sub-r3f-new');
        $this->assertSame(200, $res->getStatusCode());
        $id = (int) $res->json('data.id');
        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $id)->count());
        $this->assertNotNull(User::find($id));
    }

    public function test_R3g_a_device_ban_refusal_on_a_new_identity_creates_no_account(): void
    {
        $this->ban(['uid' => null, 'user_id' => null, 'type' => 'device', 'device_number' => 'banned-dev-r3g']);
        $res = $this->apple('sub-r3g-new', 'banned-dev-r3g');
        $this->assertNotSame(200, $res->getStatusCode());
        $this->assertNull(User::where('apple_id', 'sub-r3g-new')->first(), 'the refused sign-in created an account');
    }

    public function test_R3h_a_huawei_banned_deleted_account_answers_the_ban_contract(): void
    {
        $u = User::factory()->create(['huawei_id' => 'union-r3h', 'status' => 1]);
        $this->ban(['uid' => $u->uid, 'user_id' => $u->id, 'type' => 'normal']);
        $u->delete();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['oauth-login.cloud.huawei.com/*' => Http::response(['union_id' => 'union-r3h', 'aud' => 'our-huawei-app'], 200)]);
        $res = $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'huawei', 'huawei_id' => 'union-r3h', 'id_token' => 'tok']);
        $this->assertSame('user_banned', $res->json('code'));
        $this->assertNotNull(User::withTrashed()->find($u->id)->deleted_at);
    }
}
