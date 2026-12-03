<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\User;
use App\Services\Mail\RuntimeMailer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\LoginApple\Tests\Support\FakesAppleToken;
use Tests\TestCase;

/**
 * GET account/links tells the signed-in person (only) how the account signs in and what else it can be linked to: the email and the
 * number masked, each open sign-in method with whether the account holds it, and whether the password can be changed (an email or a
 * number is needed: the code goes there). POST account/bind carries Apple and Huawei too, and refuses an identity another account holds.
 */
class AccountLinksTest extends TestCase
{
    use DatabaseTransactions;
    use FakesAppleToken;

    /** @var array<int, string> */
    private array $tokens = [];

    private function links(User $user)
    {
        // the sanctum guard keeps the first person it authenticated for the whole test: forget it so a second person is really the second
        $this->app['auth']->forgetGuards();
        // one token per person: a newer token signs the older one out (checkLatestToken)
        $this->tokens[$user->id] ??= $user->createToken('app')->plainTextToken;

        return $this->withToken($this->tokens[$user->id])->getJson('/api/account/links');
    }

    private function mailReady(bool $ready): void
    {
        $this->instance(RuntimeMailer::class, \Mockery::mock(RuntimeMailer::class, fn ($m) => $m->shouldReceive('deliverable')->andReturn($ready)));
    }

    private function close(string $slug): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget("app_feature_status_{$slug}");
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_login_facebook');
        parent::tearDown();
    }

    private function method(array $json, string $type): ?array
    {
        return collect($json['data']['methods'])->firstWhere('type', $type);
    }

    public function test_it_needs_a_signed_in_person(): void
    {
        $this->getJson('/api/account/links')->assertUnauthorized();
    }

    public function test_an_email_account_shows_its_masked_email_and_can_change_the_password_by_email_when_mail_works(): void
    {
        $this->mailReady(true);
        $user = User::factory()->create(['email' => 'tamer.owner@example.com', 'phone' => null, 'google_id' => null]);

        $r = $this->links($user)->assertOk();

        $this->assertTrue($r->json('data.email.bound'));
        $this->assertSame('ta•••@example.com', $r->json('data.email.hint'));
        $this->assertStringNotContainsString('tamer.owner', $r->getContent());
        $this->assertTrue($r->json('data.password.by_email'));
        $this->assertFalse($r->json('data.password.by_phone'));
        $this->assertTrue($r->json('data.password.can_change'));
        $this->assertFalse($this->method($r->json(), 'google')['bound']);
    }

    public function test_an_email_account_cannot_change_the_password_when_the_server_cannot_send_mail(): void
    {
        $this->mailReady(false);
        $user = User::factory()->create(['email' => 'someone@example.com', 'phone' => null]);

        $this->assertFalse($this->links($user)->json('data.password.can_change'));
    }

    public function test_a_phone_account_shows_the_number_masked_and_can_change_the_password_by_phone(): void
    {
        $this->mailReady(false);
        $user = User::factory()->create(['email' => null, 'phone' => '+201012345678']);

        $r = $this->links($user)->assertOk();

        $phone = $this->method($r->json(), 'phone_pass');
        $this->assertTrue($phone['bound']);
        $this->assertSame('+20••••••••78', $phone['hint']);
        $this->assertStringNotContainsString('+201012345678', $r->getContent());
        $this->assertFalse($r->json('data.email.bound'));
        $this->assertTrue($r->json('data.password.by_phone'));
        $this->assertTrue($r->json('data.password.can_change'));
    }

    public function test_an_account_with_neither_an_email_nor_a_number_cannot_change_a_password(): void
    {
        $this->mailReady(true);
        $user = User::factory()->create(['email' => null, 'phone' => null, 'google_id' => 'g-' . uniqid()]);

        $r = $this->links($user)->assertOk();

        $this->assertFalse($r->json('data.password.can_change'));
        $this->assertTrue($this->method($r->json(), 'google')['bound']);
        $this->assertFalse($this->method($r->json(), 'phone_pass')['bound']);
    }

    public function test_the_apple_private_relay_address_is_not_an_email_the_code_could_reach(): void
    {
        $this->mailReady(true);
        $user = User::factory()->create(['email' => 'abc123@privaterelay.appleid.com', 'phone' => null, 'apple_id' => 'a-' . uniqid()]);

        $r = $this->links($user)->assertOk();

        $this->assertFalse($r->json('data.email.bound'));
        $this->assertFalse($r->json('data.password.can_change'));
        $this->assertTrue($this->method($r->json(), 'apple')['bound']);
    }

    public function test_a_method_whose_switch_is_closed_is_not_listed(): void
    {
        $user = User::factory()->create();
        $this->assertNotNull($this->method($this->links($user)->json(), 'facebook'));

        $this->close('login_facebook');

        $this->assertNull($this->method($this->links($user)->json(), 'facebook'));
    }

    public function test_it_answers_for_the_caller_only_whatever_the_request_names(): void
    {
        $this->mailReady(true);
        $other = User::factory()->create(['email' => 'other.person@example.com', 'phone' => '+201099999999']);
        $me = User::factory()->create(['email' => null, 'phone' => null]);

        $r = $this->withToken($me->createToken('app')->plainTextToken)->getJson('/api/account/links?user_id=' . $other->id . '&id=' . $other->id);

        $r->assertOk();
        $this->assertFalse($r->json('data.email.bound'));
        $this->assertStringNotContainsString('other.person', $r->getContent());
        $this->assertStringNotContainsString('99999999', $r->getContent());
    }

    public function test_apple_binds_to_the_account_and_is_refused_when_another_account_holds_it(): void
    {
        $claims = (object) ['sub' => 'apple-sub-' . uniqid(), 'aud' => 'com.our.app', 'iss' => 'https://appleid.apple.com'];
        config(['apple.apple_client_id' => 'com.our.app']);
        \App\Models\Setting::updateOrCreate(['key' => 'apple_client_id'], ['value' => 'com.our.app']);
        $this->fakeAppleToken($claims);
        $me = User::factory()->create(['apple_id' => null]);
        $holder = User::factory()->create(['apple_id' => $claims->sub]);
        $body = ['social_type' => 'apple', 'id_token' => 'token', 'nonce' => 'n'];

        $token = $this->tokens[$me->id] = $me->createToken('app')->plainTextToken;
        $refused = $this->withToken($token)->postJson('/api/account/bind', $body);
        $this->assertSame(407, $refused->status());
        $this->assertNull($me->fresh()->apple_id);

        $holder->forceFill(['apple_id' => null])->save();
        $this->withToken($token)->postJson('/api/account/bind', $body)->assertOk();
        $this->assertSame($claims->sub, $me->fresh()->apple_id);
        $this->assertNull($me->fresh()->google_id);
        $this->assertTrue($this->method($this->links($me)->json(), 'apple')['bound']);
    }

    public function test_huawei_binds_from_tokeninfo_and_is_refused_when_another_account_holds_it(): void
    {
        config(['loginhuawei.client_id' => 'our-huawei-app']);
        $id = 'union-' . uniqid();
        Http::fake(['oauth-login.cloud.huawei.com/*' => Http::response(['union_id' => $id, 'aud' => 'our-huawei-app'], 200)]);
        $me = User::factory()->create(['huawei_id' => null]);
        User::factory()->create(['huawei_id' => $id]);
        $body = ['social_type' => 'huawei', 'id_token' => 'token', 'huawei_id' => $id];

        $token = $this->tokens[$me->id] = $me->createToken('app')->plainTextToken;
        $this->withToken($token)->postJson('/api/account/bind', $body)->assertStatus(407);
        $this->assertNull($me->fresh()->huawei_id);

        User::query()->where('huawei_id', $id)->update(['huawei_id' => null]);
        $this->withToken($token)->postJson('/api/account/bind', $body)->assertOk();
        $this->assertSame($id, $me->fresh()->huawei_id);
    }

    public function test_the_answer_says_whether_the_account_already_holds_a_password(): void
    {
        $withPassword = User::factory()->create(['email' => 'has.password@example.com', 'password' => 'a-strong-password-1']);
        $noPassword = User::factory()->create(['email' => 'no.password@example.com', 'phone' => null, 'google_id' => 'google-sub-no-password']);
        DB::table('users')->where('id', $noPassword->id)->update(['password' => null]);

        $this->assertTrue($this->links($withPassword)->assertOk()->json('data.password.set'));
        $this->assertFalse($this->links($noPassword->fresh())->assertOk()->json('data.password.set'));
        $this->assertStringNotContainsString('a-strong-password-1', $this->links($withPassword)->getContent());
    }
}
