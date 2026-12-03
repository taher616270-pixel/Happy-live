<?php

namespace Tests\Feature\Security;

use App\Domain\Repositories\UserRepository;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The fixes of the security review of the base: a push token held by one account only, the profile name and token judged, the old-shape
 * inbox row reaching only the one it was sent to, the device list not growing from a header, the small API clean-ups.
 */
class ReviewSecurityFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function userHoldingToken(string $token): User
    {
        $u = User::factory()->create();
        $u->forceFill(['notification_id' => $token])->save();

        return $u;
    }

    private function tokenOf(User $u): ?string
    {
        return DB::table('users')->where('id', $u->id)->value('notification_id');
    }

    private function skipLatestTokenAndBan(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    public function test_the_notification_id_endpoint_takes_the_token_off_every_other_account(): void
    {
        $this->skipLatestTokenAndBan();
        $a = $this->userHoldingToken('shared-phone');
        $b = User::factory()->create();
        Sanctum::actingAs($b);

        $this->postJson('api/profile/notification-id', ['notification_id' => 'shared-phone'])->assertOk();

        $this->assertSame('shared-phone', $this->tokenOf($b));
        $this->assertNull($this->tokenOf($a), 'the account that left the phone must not keep its token');
    }

    public function test_profile_update_takes_the_token_off_every_other_account(): void
    {
        $this->skipLatestTokenAndBan();
        $a = $this->userHoldingToken('shared-phone-2');
        $b = User::factory()->create();
        Sanctum::actingAs($b);

        $this->postJson('api/profile/update', ['notification_id' => 'shared-phone-2'])->assertOk();

        $this->assertSame('shared-phone-2', $this->tokenOf($b));
        $this->assertNull($this->tokenOf($a));
    }

    public function test_a_sign_in_takes_the_token_off_every_other_account(): void
    {
        $a = $this->userHoldingToken('shared-phone-3');
        $b = User::factory()->create();

        request()->merge(['notification_id' => 'shared-phone-3']);
        app(UserRepository::class)->updateIsLogout($b, 0);

        $this->assertSame('shared-phone-3', $this->tokenOf($b));
        $this->assertNull($this->tokenOf($a));
    }

    public function test_profile_update_refuses_a_long_or_array_name_and_an_oversized_token_and_strips_invisible_characters(): void
    {
        $this->skipLatestTokenAndBan();
        $me = User::factory()->create(['name' => 'Before']);
        Sanctum::actingAs($me);

        foreach ([['name' => str_repeat('a', 51)], ['name' => ['x']], ['notification_id' => str_repeat('t', 256)]] as $body) {
            $json = $this->postJson('api/profile/update', $body)->json();
            $this->assertNotSame(true, $json['success'] ?? null, json_encode($body));
        }
        $this->assertSame('Before', $me->fresh()->name);

        $this->postJson('api/profile/update', ['name' => "Sam\u{202E}ir\u{200B} "])->assertOk();
        $this->assertSame('Samir', $me->fresh()->name);
    }

    public function test_a_device_header_does_not_add_device_rows_beyond_the_accounts_own_device(): void
    {
        Cache::flush();
        $me = User::factory()->create();
        $me->forceFill(['device_token' => 'my-real-device-0001'])->save();
        $token = $me->createToken('api_token')->plainTextToken;
        $count = fn () => DB::table('user_devices_histories')->where('user_id', $me->id)->count();
        $before = $count();

        foreach (['spoof-device-0000001', 'spoof-device-0000002'] as $i => $device) {
            $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-Device-Token' => $device, 'X-Device-Model' => 'm' . $i, 'X-OS-Version' => 'Android 15'])
                ->getJson('api/users/' . $me->id);
        }
        $this->assertSame($before, $count(), 'a device that is not the account\'s own is not added from a header');

        $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-Device-Token' => 'my-real-device-0001', 'X-Device-Model' => 'Pixel', 'X-OS-Version' => 'Android 15'])
            ->getJson('api/users/' . $me->id);
        $this->assertSame($before + 1, $count(), 'the account\'s own device is recorded');
    }

    public function test_the_account_delete_note_is_bounded(): void
    {
        $this->skipLatestTokenAndBan();
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $this->postJson('api/account/delete', ['note' => str_repeat('n', 501)])->assertStatus(422);
        $this->assertNotNull(User::find($me->id));
    }
    public function test_a_user_card_never_carries_another_accounts_push_token(): void
    {
        $this->skipLatestTokenAndBan();
        $a = User::factory()->create();
        $b = $this->userHoldingToken('b-secret-fcm-token');

        Sanctum::actingAs($a);
        foreach (['api/users/' . $b->id, 'api/users/v2/' . $b->id, 'api/users/details?users_ids=' . $b->id] as $url) {
            $res = $this->getJson($url);
            $this->assertStringNotContainsString('b-secret-fcm-token', $res->getContent(), $url);
        }
        $this->assertSame('', $this->getJson('api/users/' . $b->id)->json('data.notification_id'), 'the key stays, empty');

        Sanctum::actingAs($b);
        $this->assertSame('b-secret-fcm-token', $this->getJson('api/users/' . $b->id)->json('data.notification_id'), 'its owner still gets it');
    }
}
