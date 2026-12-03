<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Models\Ban;
use App\Models\Code;
use App\Models\User;
use App\Services\Otp\OtpCodes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Modules\LoginApple\Tests\Support\FakesAppleToken;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Modules\LoginPhone\Services\Otp\OtpProviderService;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** Youssef, login wave (int/base-1030 a2beab1b8): every test asserts the SAFE behaviour, so a red test is a proven hole. Local DB only. */
final class YoussefLoginWaveAttackTest extends TestCase
{
    use DatabaseTransactions;
    use FakesAppleToken;
    use FakesGoogleToken;
    use ProvisionsAdminRbac;

    private const PHONE = '201001234567';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        config(['apple.apple_client_id' => 'com.example.ours', 'app.google_client_id' => 'g-client']);
        DB::table('settings')->whereIn('key', ['apple_client_id', 'google_client_id', 'huawei_client_id'])->delete();
        foreach (['login_phone', 'login_apple', 'login_huawei', 'advanced_login'] as $slug) {
            AppFeature::query()->updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
        }
        Cache::flush();
    }

    private function serverCodes(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'phone_otp_provider'], ['value' => 'twilio', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        Cache::forever('phone_otp_provider', 'twilio');
    }

    private function issue(string $phone): string
    {
        (new OtpProviderService())->sendOtp($phone);

        return (string) Code::where('phone', OtpProviderService::normalizePhone($phone))->whereNull('aid')->where('used', false)->latest('id')->value('code');
    }

    private function dev(): array
    {
        return ['X-Device-Token' => 'dev-' . uniqid('', true)];
    }

    // ---------------------------------------------------------------- Y2: phone password reset

    private function phoneUser(string $password = 'OldPass123!x'): User
    {
        $u = User::factory()->create(['phone' => self::PHONE, 'password' => $password, 'status' => 1]);
        $u->forceFill(['password' => $password])->save();

        return $u;
    }

    public function test_Y2a_forget_password_enforces_the_same_minimum_as_the_email_reset(): void
    {
        $this->serverCodes();
        $u = $this->phoneUser();
        $code = $this->issue(self::PHONE);
        $res = $this->postJson('/api/auth/forget_password', ['phone' => self::PHONE, 'code' => $code, 'password' => '1']);
        fwrite(STDERR, "\n[Y2a] forget_password with password '1': HTTP " . $res->getStatusCode() . ' ' . $res->getContent());
        $this->assertNotSame(200, $res->getStatusCode(), 'a one-character password was accepted (email reset demands min:8)');
        $this->assertFalse(\Hash::check('1', (string) $u->fresh()->password));
    }

    public function test_Y2b_forget_password_ends_the_sessions_signed_in_with_the_old_password(): void
    {
        $this->serverCodes();
        $u = $this->phoneUser();
        $u->createToken('stolen-session');
        $code = $this->issue(self::PHONE);
        $res = $this->postJson('/api/auth/forget_password', ['phone' => self::PHONE, 'code' => $code, 'password' => 'NewStrongPass9!']);
        $this->assertSame(200, $res->getStatusCode(), $res->getContent());
        $left = $u->tokens()->count();
        fwrite(STDERR, "\n[Y2b] tokens left after a phone password reset: $left");
        $this->assertSame(0, $left, 'the old sessions survive a password reset (EmailAuthController::reset deletes them)');
    }

    public function test_Y2c_register_by_phone_enforces_a_password_minimum(): void
    {
        $this->serverCodes();
        $code = $this->issue('201007770001');
        $res = $this->withHeaders($this->dev())->postJson('/api/auth/register', ['phone' => '201007770001', 'code' => $code, 'password' => '1', 'type' => 'phone_pass', 'uid' => null]);
        fwrite(STDERR, "\n[Y2c] register with password '1': HTTP " . $res->getStatusCode());
        $this->assertNotSame(200, $res->getStatusCode(), 'phone sign-up accepted a one-character password (email sign-up demands min:8)');
    }

    // ---------------------------------------------------------------- Y3: delete + sign in again escapes a ban

    private function appleLogin(string $sub)
    {
        $this->fakeAppleToken((object) ['sub' => $sub, 'aud' => 'com.example.ours', 'iss' => 'https://appleid.apple.com', 'email' => $sub . '@privaterelay.appleid.com']);

        return $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'apple', 'id_token' => 'tok', 'name' => 'A']);
    }

    private function huaweiLogin(string $id)
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['oauth-login.cloud.huawei.com/*' => Http::response(['union_id' => $id, 'sub' => 'o-' . $id], 200)]);

        return $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'huawei', 'huawei_id' => $id, 'id_token' => 'tok', 'name' => 'H']);
    }

    private function ban(User $u, string $type, ?string $restriction = null): void
    {
        Ban::create(['uid' => $u->uid, 'user_id' => $u->id, 'type' => $type, 'restriction' => $restriction, 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
    }

    public function test_Y3a_apple_sign_in_after_delete_returns_to_the_same_account_so_its_restriction_follows(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-y3a', 'status' => 1]);
        $this->ban($u, 'restriction', 'chat');
        $u->delete();   // account/delete is open to a restricted user (generalBan skips restriction bans)

        $res = $this->appleLogin('sub-y3a');
        $live = User::where('apple_id', 'sub-y3a')->first();
        fwrite(STDERR, "\n[Y3a] old id {$u->id}, live account after Apple sign-in: " . ($live?->id ?? 'none') . ' HTTP ' . $res->getStatusCode());
        $this->assertTrue($live === null || $live->id === $u->id, 'Apple sign-in minted a NEW account (new id): the restriction ban keyed on the old id is gone');
    }

    public function test_Y3b_a_ban_on_a_deleted_apple_account_still_stops_the_same_apple_identity(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-y3b', 'status' => 1]);
        $u->delete();
        $this->ban($u, 'normal');

        $res = $this->appleLogin('sub-y3b');
        fwrite(STDERR, "\n[Y3b] banned+deleted apple identity signs in: HTTP " . $res->getStatusCode() . ' ' . substr($res->getContent(), 0, 120));
        $this->assertNotSame(200, $res->getStatusCode(), 'a banned (deleted) Apple identity got a fresh account and a token');
    }

    public function test_Y3e_control_a_ban_on_a_live_apple_account_does_refuse_the_sign_in(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-y3e', 'status' => 1]);
        $this->ban($u, 'normal');
        $this->assertNotSame(200, $this->appleLogin('sub-y3e')->getStatusCode());
    }

    public function test_Y3c_huawei_sign_in_after_delete_returns_to_the_same_account(): void
    {
        $u = User::factory()->create(['huawei_id' => 'union-y3c', 'status' => 1]);
        $this->ban($u, 'restriction', 'chat');
        $u->delete();

        $res = $this->huaweiLogin('union-y3c');
        $live = User::where('huawei_id', 'union-y3c')->first();
        fwrite(STDERR, "\n[Y3c] old id {$u->id}, live account after Huawei sign-in: " . ($live?->id ?? 'none') . ' HTTP ' . $res->getStatusCode());
        $this->assertTrue($live === null || $live->id === $u->id, 'Huawei sign-in minted a NEW account: restriction/ban history is gone');
    }

    public function test_Y3d_a_refused_recall_of_a_banned_account_leaves_it_deleted(): void
    {
        $u = User::factory()->create(['apple_id' => 'sub-y3d', 'status' => 1]);
        $u->delete();
        $this->ban($u, 'normal');
        $this->fakeAppleToken((object) ['sub' => 'sub-y3d', 'aud' => 'com.example.ours', 'iss' => 'https://appleid.apple.com']);
        $res = $this->withHeaders($this->dev())->postJson('/api/auth/recall-account', ['type' => 'apple', 'id_token' => 'tok']);
        $this->assertNotSame(200, $res->getStatusCode());
        $stillDeleted = User::withTrashed()->find($u->id)->deleted_at !== null;
        fwrite(STDERR, "\n[Y3d] recall refused (HTTP " . $res->getStatusCode() . '), still deleted: ' . var_export($stillDeleted, true));
        $this->assertTrue($stillDeleted, 'the refused recall already restored the banned account (restore() runs before the ban check)');
    }

    // ---------------------------------------------------------------- Y4: a stranger burns the owner's code

    public function test_Y4_wrong_guesses_from_a_stranger_must_not_burn_the_owners_live_code(): void
    {
        $this->serverCodes();
        $code = $this->issue(self::PHONE);   // the OWNER asked for it
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.' . (10 + $i)])->postJson('/api/auth/forget_password', ['phone' => self::PHONE, 'password' => 'NewStrongPass9!', 'code' => '00000' . $i]);
        }
        $ok = (new OtpProviderService())->verify(self::PHONE, $code);
        fwrite(STDERR, "\n[Y4] owner's correct code after 5 wrong guesses from 5 other addresses: " . var_export($ok, true));
        $this->assertTrue($ok, 'five anonymous wrong guesses burned the owner\'s code (OtpCodes::isValidate counts per code, not per address like redeem())');
    }

    // ---------------------------------------------------------------- Y5: check-phone

    public function test_Y5_check_phone_is_throttled(): void
    {
        $codes = [];
        for ($i = 0; $i < 40; $i++) {
            $codes[] = $this->postJson('/api/check-phone', ['phone' => '2010000' . str_pad((string) $i, 5, '0', STR_PAD_LEFT)])->getStatusCode();
        }
        fwrite(STDERR, "\n[Y5] 40 check-phone from one address: " . json_encode(array_count_values($codes)));
        $this->assertContains(429, $codes, 'unauthenticated check-phone answers account existence with no throttle at all');
    }

    // ---------------------------------------------------------------- Y6: huawei audience unconfigured

    public function test_Y6_huawei_refuses_when_no_client_id_is_configured_like_google_and_apple_do(): void
    {
        config(['loginhuawei.client_id' => '']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['oauth-login.cloud.huawei.com/*' => Http::response(['union_id' => 'u-y6', 'sub' => 'o-y6', 'aud' => 'com.some.other.app'], 200)]);
        $res = $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'huawei', 'huawei_id' => 'u-y6', 'id_token' => 'tok', 'name' => 'H']);
        fwrite(STDERR, "\n[Y6] huawei, no client id, token of another app: HTTP " . $res->getStatusCode());
        $this->assertNotSame(200, $res->getStatusCode(), 'a token whose aud is another app was accepted because the audience is not configured');
    }

    // ---------------------------------------------------------------- Y8: google restore-by-email

    public function test_Y8_google_sign_in_that_restores_a_deleted_account_by_email_keeps_working_the_next_time(): void
    {
        $u = User::factory()->create(['email' => 'y8@example.com', 'status' => 1]);
        $u->delete();
        $claims = ['sub' => 'g-y8', 'email' => 'y8@example.com', 'email_verified' => true];
        $this->fakeGoogleToken($claims);
        $first = $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'google', 'google_id' => 'g-y8', 'id_token' => 'tok']);
        $second = $this->withHeaders($this->dev())->postJson('/api/auth/login', ['type' => 'google', 'google_id' => 'g-y8', 'id_token' => 'tok']);
        fwrite(STDERR, "\n[Y8] first " . $first->getStatusCode() . ' second ' . $second->getStatusCode() . ' ' . substr($second->getContent(), 0, 100) . ' google_id=' . var_export(User::find($u->id)?->google_id, true));
        $this->assertSame(200, $first->getStatusCode());
        $this->assertSame(200, $second->getStatusCode(), 'the restored account never got google_id: the second sign-in is refused');
    }
}
