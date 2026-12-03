<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\AppFeature;
use App\Models\Ban;
use App\Models\Code;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Modules\LoginApple\Tests\Support\FakesAppleToken;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Modules\LoginPhone\Services\Otp\OtpProviderService;
use Tests\TestCase;

/** Youssef round 2 on tamer/wave-1030 27a0e8fe5: siblings of the fixed holes. Red = still open. */
final class YoussefLoginWaveRound2Test extends TestCase
{
    use DatabaseTransactions;
    use FakesAppleToken;
    use FakesGoogleToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        config(['apple.apple_client_id' => 'com.example.ours', 'app.google_client_id' => 'g-client']);
        DB::table('settings')->whereIn('key', ['apple_client_id', 'google_client_id'])->delete();
        foreach (['login_phone', 'login_apple', 'advanced_login'] as $slug) {
            AppFeature::query()->updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
        }
        DB::table('settings')->updateOrInsert(['key' => 'phone_otp_provider'], ['value' => 'twilio', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        Cache::forever('phone_otp_provider', 'twilio');
    }

    private function dev(?string $d = null): array
    {
        return ['X-Device-Token' => $d ?? 'dev-' . uniqid('', true)];
    }

    private function issue(string $phone): string
    {
        (new OtpProviderService())->sendOtp($phone);

        return (string) Code::where('phone', OtpProviderService::normalizePhone($phone))->whereNull('aid')->where('used', false)->latest('id')->value('code');
    }

    private function appleTok(string $sub): void
    {
        $this->fakeAppleToken((object) ['sub' => $sub, 'aud' => 'com.example.ours', 'iss' => 'https://appleid.apple.com']);
    }

    private function ban(array $over): void
    {
        Ban::create(array_merge(['user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x'], $over));
    }

    public function test_P1_the_old_app_register_without_a_type_also_demands_8_characters(): void
    {
        $code = $this->issue('201007770002');
        $res = $this->withHeaders($this->dev())->postJson('/api/auth/register', ['phone' => '201007770002', 'code' => $code, 'password' => '1', 'uid' => null]);
        fwrite(STDERR, "\n[P1] untyped register pw 1: " . $res->getStatusCode());
        $this->assertNotSame(200, $res->getStatusCode());
    }

    public function test_P2_reset_password_of_a_signed_in_user_demands_8_characters(): void
    {
        $u = User::factory()->create(['phone' => '201007770003', 'status' => 1]);
        $code = $this->issue('201007770003');
        Sanctum::actingAs($u);
        $res = $this->postJson('/api/account/reset_password', ['phone' => '201007770003', 'code' => $code, 'password' => '1', 'type' => false]);
        fwrite(STDERR, "\n[P2] reset_password pw 1: " . $res->getStatusCode());
        $this->assertNotSame(200, $res->getStatusCode());
    }

    public function test_P3_bind_phone_demands_8_characters_from_an_account_that_has_no_password(): void
    {
        $u = User::factory()->create(['phone' => null, 'status' => 1]);
        DB::table('users')->where('id', $u->id)->update(['password' => null]);
        Sanctum::actingAs($u->fresh());
        // one code for both tries: the password is judged before the code is spent, so the refused try leaves it usable (a second code is refused for two minutes)
        $code = $this->issue('201007770004');
        $res = $this->postJson('/api/account/bind', ['phone' => '201007770004', 'code' => $code, 'password' => '1']);
        $this->assertNotSame(200, $res->getStatusCode(), 'a one-character password was accepted');
        $this->assertNotSame('+201007770004', $u->fresh()->phone, 'bound with a one-character password');

        $res = $this->postJson('/api/account/bind', ['phone' => '201007770004', 'code' => $code, 'password' => 'long-enough-1']);
        $this->assertSame(200, $res->getStatusCode());
        // one number however it is typed: it is stored with its plus (login_phone 1.3.1)
        $this->assertSame('+201007770004', $u->fresh()->phone);
    }

    public function test_P3_bind_phone_to_an_account_that_has_a_password_keeps_that_password(): void
    {
        // since 6eaa5e867 the password sent with the number is ignored when the account already holds one: not checked, and not stored
        $u = User::factory()->create(['phone' => null, 'status' => 1]);
        $before = (string) $u->fresh()->password;
        $this->assertNotSame('', $before, 'the factory account holds a password');
        Sanctum::actingAs($u);
        $res = $this->postJson('/api/account/bind', ['phone' => '201007770004', 'code' => $this->issue('201007770004'), 'password' => '1']);
        $this->assertSame(200, $res->getStatusCode());
        // one number however it is typed: it is stored with its plus (login_phone 1.3.1)
        $this->assertSame('+201007770004', $u->fresh()->phone);
        $this->assertSame($before, (string) $u->fresh()->password, 'a sent password must not replace the one the account holds');
    }

    public function test_P4_the_refusal_of_a_banned_deleted_account_keeps_the_ban_contract_code(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-p4', 'status' => 1]);
        $u->delete();
        $this->ban(['uid' => $u->uid, 'user_id' => $u->id, 'type' => 'normal']);
        $this->appleTok('sub-p4');
        $res = $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'apple', 'id_token' => 'tok']);
        $rec = $this->withHeaders($this->dev())->postJson('/api/auth/recall-account', ['type' => 'apple', 'id_token' => 'tok']);
        fwrite(STDERR, "\n[P4] login " . $res->getStatusCode() . ' ' . substr($res->getContent(), 0, 140) . "\n[P4] recall " . $rec->getStatusCode() . ' ' . substr($rec->getContent(), 0, 140));
        $this->assertSame('user_banned', $res->json('code'), 'login: the app reads code=user_banned to pick the ban screen');
        $this->assertSame('user_banned', $rec->json('code'), 'recall: same');
    }

    public function test_P5_a_device_ban_on_the_request_device_leaves_the_deleted_account_deleted(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-p5', 'status' => 1]);
        $u->delete();
        $this->ban(['uid' => null, 'user_id' => null, 'type' => 'device', 'device_number' => 'banned-device-p5']);
        $this->appleTok('sub-p5');
        $res = $this->withHeaders($this->dev('banned-device-p5'))->postJson('/api/auth/login', ['type' => 'apple', 'id_token' => 'tok']);
        $deleted = User::withTrashed()->find($u->id)->deleted_at !== null;
        fwrite(STDERR, "\n[P5] login " . $res->getStatusCode() . ' still deleted: ' . var_export($deleted, true));
        $this->assertNotSame(200, $res->getStatusCode());
        $this->assertTrue($deleted, 'a refused sign-in from a banned device restored the account');
    }

    public function test_P6_google_restore_by_email_never_overwrites_another_google_identity_on_the_account(): void
    {
        $u = User::factory()->create(['email' => 'p6@example.com', 'google_id' => 'g-original', 'status' => 1]);
        $u->delete();
        $this->fakeGoogleToken(['sub' => 'g-someone-else', 'email' => 'p6@example.com', 'email_verified' => true]);
        $res = $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'google', 'google_id' => 'g-someone-else', 'id_token' => 'tok']);
        fwrite(STDERR, "\n[P6] " . $res->getStatusCode() . ' google_id now ' . var_export(User::withTrashed()->find($u->id)->google_id, true));
        $this->assertSame('g-original', User::withTrashed()->find($u->id)->google_id);
    }

    public function test_P7_a_typo_prone_owner_still_resets_with_the_right_code_after_two_typos(): void
    {
        $user = User::factory()->create(['phone' => '201007770005', 'password' => 'OldPass123!x', 'status' => 1]);
        $code = $this->issue('201007770005');
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/auth/forget_password', ['phone' => '201007770005', 'code' => '00000' . $i, 'password' => 'NewStrongPass9!']);
        }
        $b = $this->postJson('/api/auth/forget_password', ['phone' => '201007770005', 'code' => $code, 'password' => 'NewStrongPass9!']);
        fwrite(STDERR, "
[P7] reset " . $b->getStatusCode());
        $this->assertSame(200, $b->getStatusCode(), 'two typos locked the owner out of the reset');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewStrongPass9!', (string) $user->fresh()->password));
    }
}
