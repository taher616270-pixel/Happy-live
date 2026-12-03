<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Modules\AdvancedLogin\Services\Social\SocialAccounts;
use Modules\AdvancedLogin\Services\Social\SocialIdentity;
use Modules\LoginApple\Services\AppleAccounts;
use Modules\LoginHuawei\Services\HuaweiAccounts;
use Modules\LoginHuawei\Services\HuaweiIdToken;
use Tests\TestCase;

/**
 * Adam's review of the sign-in add-ons: a platform id differing only by case is another person; the names are cut to 60 like the social
 * ones; an expired Huawei token is refused. Each case builds the shape that was wrong.
 */
final class LoginIdentityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_platform_id_that_differs_only_by_case_is_not_the_same_account(): void
    {
        $owner = User::factory()->create(['facebook_id' => 'abcdef']);

        // the column is case-insensitive: the unique index refuses the second row, so the sign-in fails; it never opens the owner's account
        $returned = null;
        try {
            $returned = app(SocialAccounts::class)->findOrCreate('facebook_id', new SocialIdentity('AbCdEf', 'Other'), []);
        } catch (\Throwable) {
        }
        $this->assertTrue($returned === null || $returned->id !== $owner->id, 'AbCdEf must not open the account of abcdef');

        $same = app(SocialAccounts::class)->findOrCreate('facebook_id', new SocialIdentity('abcdef', 'Owner'), []);
        $this->assertSame($owner->id, $same->id, 'the exact id is still the same account');
    }

    public function test_binding_still_refuses_an_id_that_another_account_holds_whatever_its_case(): void
    {
        User::factory()->create(['facebook_id' => 'abcdef']);
        $me = User::factory()->create();

        $this->assertTrue(app(SocialAccounts::class)->takenByAnother('facebook_id', (int) $me->id, 'AbCdEf'));
    }

    public function test_a_long_apple_name_is_cut_to_sixty(): void
    {
        request()->headers->set('X-Device-Token', 'device-' . uniqid());
        $user = app(AppleAccounts::class)->findOrCreate('apple-long-' . uniqid(), null, ['name' => str_repeat('ب', 200)]);

        $this->assertSame(60, mb_strlen((string) $user->fresh()->name));
    }

    public function test_a_long_huawei_name_is_cut_to_sixty(): void
    {
        request()->headers->set('X-Device-Token', 'device-' . uniqid());
        $user = app(HuaweiAccounts::class)->findOrCreate(['huawei_id' => 'hw-long-' . uniqid(), 'name' => str_repeat('x', 200)]);

        $this->assertSame(60, mb_strlen((string) $user->fresh()->name));
    }

    public function test_a_huawei_token_past_its_exp_is_refused_and_a_live_one_passes(): void
    {
        config(['loginhuawei.client_id' => 'our-huawei-app-id']);
        $extra = [];
        Http::fake(['oauth-login.cloud.huawei.com/*' => function () use (&$extra) {
            return Http::response(['sub' => 'hw-1', 'aud' => 'our-huawei-app-id'] + $extra, 200);
        }]);

        foreach ([time() - 10, (string) (time() - 10), 'soon', null] as $exp) {
            $extra = ['exp' => $exp];
            $this->assertNull(app(HuaweiIdToken::class)->identity('t', 'hw-1'), 'exp ' . var_export($exp, true));
        }

        $extra = ['exp' => time() + 600];
        $this->assertSame('hw-1', app(HuaweiIdToken::class)->identity('t', 'hw-1'));

        $extra = [];
        $this->assertSame('hw-1', app(HuaweiIdToken::class)->identity('t', 'hw-1'), 'no exp in the answer: nothing to check');
    }
}
