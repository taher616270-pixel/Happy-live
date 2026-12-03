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
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * A deleted account that signs in again with Apple, Huawei or Google comes back under its OWN id (so its history follows it); one with a
 * running ban or restriction stays deleted and the sign-in is refused.
 */
final class DeletedProviderAccountsComeBackTest extends TestCase
{
    use DatabaseTransactions;
    use FakesAppleToken;
    use FakesGoogleToken;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        config(['apple.apple_client_id' => 'com.example.ours', 'app.google_client_id' => 'g-client', 'loginhuawei.client_id' => 'our-huawei-app']);
        DB::table('settings')->whereIn('key', ['apple_client_id', 'google_client_id', 'huawei_client_id'])->delete();
        foreach (['login_apple', 'login_huawei', 'advanced_login'] as $slug) {
            AppFeature::query()->updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
        }
        Cache::flush();
    }

    private function dev(): array
    {
        return ['X-Device-Token' => 'dev-' . uniqid('', true)];
    }

    private function huawei(string $id)
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['oauth-login.cloud.huawei.com/*' => Http::response(['union_id' => $id, 'sub' => 'o-' . $id, 'aud' => 'our-huawei-app'], 200)]);

        return $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'huawei', 'huawei_id' => $id, 'id_token' => 'tok', 'name' => 'H']);
    }

    private function apple(string $sub)
    {
        $this->fakeAppleToken((object) ['sub' => $sub, 'aud' => 'com.example.ours', 'iss' => 'https://appleid.apple.com']);

        return $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'apple', 'id_token' => 'tok', 'name' => 'A']);
    }

    private function google(string $sub, string $email)
    {
        $this->fakeGoogleToken(['sub' => $sub, 'email' => $email, 'email_verified' => true]);

        return $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'google', 'google_id' => $sub, 'id_token' => 'tok']);
    }

    private function restrict(User $u): void
    {
        Ban::create(['uid' => $u->uid, 'user_id' => $u->id, 'type' => 'restriction', 'restriction' => 'chat', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
    }

    public function test_a_clean_deleted_huawei_account_comes_back_under_its_own_id(): void
    {
        $u = User::factory()->create(['huawei_id' => 'union-back', 'status' => 1]);
        $u->delete();

        $this->huawei('union-back')->assertOk();

        $this->assertSame(1, User::withTrashed()->where('huawei_id', 'union-back')->count());
        $this->assertNull(User::withTrashed()->find($u->id)->deleted_at);
    }

    public function test_a_deleted_huawei_account_with_a_running_restriction_stays_deleted(): void
    {
        $u = User::factory()->create(['huawei_id' => 'union-held', 'status' => 1]);
        $this->restrict($u);
        $u->delete();

        $this->assertNotSame(200, $this->huawei('union-held')->getStatusCode());

        $this->assertNotNull(User::withTrashed()->find($u->id)->deleted_at);
        $this->assertSame(1, User::withTrashed()->where('huawei_id', 'union-held')->count());
    }

    public function test_a_clean_deleted_apple_account_comes_back_under_its_own_id(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-back', 'status' => 1]);
        $u->delete();

        $this->apple('sub-back')->assertOk();

        $this->assertNull(User::withTrashed()->find($u->id)->deleted_at);
        $this->assertSame(1, User::withTrashed()->where('apple_id', 'sub-back')->count());
    }

    public function test_a_deleted_google_account_with_a_running_restriction_stays_deleted(): void
    {
        $u = User::factory()->create(['email' => 'held@example.com', 'status' => 1]);
        $this->restrict($u);
        $u->delete();

        $this->assertNotSame(200, $this->google('g-held', 'held@example.com')->getStatusCode());

        $this->assertNotNull(User::withTrashed()->find($u->id)->deleted_at);
    }
}
