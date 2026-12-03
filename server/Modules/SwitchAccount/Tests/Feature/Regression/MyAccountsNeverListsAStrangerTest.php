<?php

namespace Modules\SwitchAccount\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\SwitchAccount\Entities\UserAccount;

/**
 * backend#149: GET /api/my-accounts lists only accounts the caller proved to own with POST /api/add-account (the other
 * account's token). A device token is the client's own claim: signing in links nothing, and no read trusts it.
 */
class MyAccountsNeverListsAStrangerTest extends RegressionTestCase
{
    private function others(string $bearer): array
    {
        $res = $this->withHeader('Authorization', 'Bearer ' . $bearer)->getJson('/api/my-accounts');
        $res->assertOk();

        return collect($res->json('data.other'))->pluck('id')->all();
    }

    public function test_signing_in_with_a_shared_device_token_links_nothing_and_lists_no_stranger(): void
    {
        $shared = 'shared-device-' . uniqid();
        $victim = $this->makeUser(['notification_id' => null, 'device_token' => $shared]);
        $me = $this->makeUser(['notification_id' => null, 'phone' => '+2010' . random_int(10000000, 99999999), 'password' => 'Correct-Horse-1']);

        $login = $this->withHeaders(['X-Device-Token' => $shared])->postJson('/api/auth/login', [
            'type' => 'phone_pass', 'phone' => $me->phone, 'password' => 'Correct-Horse-1', 'device_token' => $shared,
        ]);
        $this->assertSame(200, $login->getStatusCode(), $login->getContent());

        $this->assertNotContains($victim->id, $this->others((string) $login->json('data.auth_token')));
        $this->assertSame(0, DB::table('user_accounts')->where('parent_user_id', $me->id)->orWhere('child_user_id', $me->id)->count(), 'a sign-in writes no link');
    }

    public function test_an_account_added_with_its_token_is_listed(): void
    {
        $shared = 'shared-device-' . uniqid();
        $me = $this->makeUser(['notification_id' => null, 'device_token' => $shared]);
        $mine = $this->makeUser(['notification_id' => null, 'device_token' => $shared]);

        $myToken = $me->createToken('api_token')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $myToken)
            ->postJson('/api/add-account', ['token_new_account' => $mine->createToken('api_token')->plainTextToken])
            ->assertOk();

        $this->assertContains($mine->id, $this->others($myToken));
    }

    public function test_an_account_that_signed_in_on_this_device_but_was_never_added_is_not_listed(): void
    {
        $shared = 'shared-device-' . uniqid();
        $other = $this->makeUser(['notification_id' => null, 'device_token' => $shared, 'is_logout' => 0]);
        $me = $this->makeUser(['notification_id' => null, 'device_token' => $shared]);
        $other->createToken('api_token');
        DB::table('user_devices_histories')->insert(['user_id' => $other->id, 'device_token' => $shared, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNotContains($other->id, $this->others($me->createToken('api_token')->plainTextToken));
    }

    public function test_links_between_two_other_accounts_on_my_device_are_never_read(): void
    {
        $shared = 'shared-device-' . uniqid();
        $a = $this->makeUser(['notification_id' => null]);
        $b = $this->makeUser(['notification_id' => null]);
        UserAccount::create(['parent_user_id' => $a->id, 'child_user_id' => $b->id, 'device_token' => $shared, 'key' => (string) Str::uuid(), 'expire' => 30]);
        $me = $this->makeUser(['notification_id' => null, 'device_token' => $shared]);

        $o = $this->others($me->createToken('api_token')->plainTextToken);
        $this->assertNotContains($a->id, $o);
        $this->assertNotContains($b->id, $o);
    }

    public function test_switching_accounts_links_nothing_new(): void
    {
        $me = $this->makeUser(['notification_id' => null, 'device_token' => 'd-' . uniqid()]);
        $mine = $this->makeUser(['notification_id' => null, 'device_token' => 'd-' . uniqid()]);
        $stranger = $this->makeUser(['notification_id' => null, 'device_token' => $mine->device_token]);
        $myToken = $me->createToken('api_token')->plainTextToken;
        $mineToken = $mine->createToken('api_token')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $myToken)->postJson('/api/add-account', ['token_new_account' => $mineToken])->assertOk();
        $key = UserAccount::where('parent_user_id', $me->id)->value('key');
        $before = DB::table('user_accounts')->count();

        $this->withHeader('Authorization', 'Bearer ' . $myToken)->postJson('/api/switch-account', ['key' => $key, 'token' => $mineToken])->assertOk();

        $this->assertSame($before, DB::table('user_accounts')->count());
        $this->assertSame(0, DB::table('user_accounts')->where('parent_user_id', $stranger->id)->orWhere('child_user_id', $stranger->id)->count());
    }
}
