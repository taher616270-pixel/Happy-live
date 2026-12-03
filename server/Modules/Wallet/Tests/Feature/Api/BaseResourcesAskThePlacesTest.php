<?php

namespace Modules\Wallet\Tests\Feature\Api;

use App\Http\Resources\Api\V1\MyDataResource;
use App\Http\Resources\Api\V1\UserResource;
use Modules\Wallet\Http\Resources\WithdrawTypeResource;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Entities\PaymentWithdrawType;
use Tests\TestCase;

/**
 * The four resources the base answers from the places (UserPayload) and no longer from a feature call by name. The features are replaced by
 * fakes under their own owner names so the test pins what the RESOURCE does with a place: it adds what is registered (the shares of the
 * total views, the keys of the me answer), returns the caller's default when nothing is, and never reads a feature.
 */
class BaseResourcesAskThePlacesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        UserPayload::flush();
    }

    protected function tearDown(): void
    {
        UserPayload::flush();
        parent::tearDown();
    }

    public function test_the_total_views_of_the_me_answer_and_the_user_answer_are_the_sum_of_every_share_plus_the_profile_visits(): void
    {
        $user = User::factory()->create();
        UserPayload::share('total_views', 'first', fn (int $id) => 10);
        UserPayload::share('total_views', 'second', fn (int $id) => 5);
        try {
            app(\Modules\Profile\Social\Api\ProfileVisits::class);
        } catch (\Illuminate\Contracts\Container\BindingResolutionException) {
            $this->markTestSkipped('the profile visits are the social feature answer');
        }
        $visits = (int) app(\Modules\Profile\Social\Api\ProfileVisits::class)->count((int) $user->id);

        $me = (new MyDataResource(User::query()->find($user->id)))->resolve(request());
        $other = (new UserResource(User::query()->find($user->id)))->resolve(request());

        $this->assertSame(15 + $visits, (int) $me['total_views'], 'me: every installed share is added');
        $this->assertSame(15 + $visits, (int) $other['total_views'], 'user: the same sum');

        UserPayload::flush();
        $me = (new MyDataResource(User::query()->find($user->id)))->resolve(request());
        $other = (new UserResource(User::query()->find($user->id)))->resolve(request());
        // the profile visits are the share of the profile feature now (UserPayload 'total_views', owner 'profile'): with no share registered the answer has no such key
        $this->assertArrayNotHasKey('total_views', $me, 'no feature installed: the base adds no total_views of its own');
        $this->assertArrayNotHasKey('total_views', $other);
    }

    public function test_the_me_answer_carries_the_keys_the_installed_features_add_and_not_when_none_is(): void
    {
        $user = User::factory()->create();
        UserPayload::extend('my_data', 'one', fn (User $u) => ['one_key' => 'one']);
        UserPayload::extend('my_data', 'two', fn (User $u) => ['two_key' => 2]);

        $with = (new MyDataResource(User::query()->find($user->id)))->resolve(request());
        $this->assertSame('one', $with['one_key'] ?? null);
        $this->assertSame(2, $with['two_key'] ?? null);

        UserPayload::flush();
        $without = (new MyDataResource(User::query()->find($user->id)))->resolve(request());
        $this->assertArrayNotHasKey('one_key', $without);
        $this->assertArrayNotHasKey('charge_level', $without);
    }

    public function test_the_withdraw_type_is_connected_only_when_a_feature_says_so_and_never_without_one(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('payment_withdraw_types')) {
            $this->markTestSkipped('needs the payment_withdraw_types table (the payment gateways feature is not installed here)');
        }
        $user = User::factory()->create();
        $type = PaymentWithdrawType::create(['name' => 'places', 'name_en' => 'places', 'min_value' => 5, 'exchange_rate' => 1]);
        $typeId = (int) $type->id;
        Sanctum::actingAs($user);

        $this->assertFalse((new WithdrawTypeResource($type))->toArray(request())['is_conected'], 'nobody registered the part: not connected');

        UserPayload::register('connected_withdraw_methods', 'fake', fn (User $u) => [$typeId]);
        $this->assertTrue((new WithdrawTypeResource($type))->toArray(request())['is_conected'], 'the part lists this type');

        UserPayload::register('connected_withdraw_methods', 'fake', fn (User $u) => [$typeId + 1]);
        $this->assertFalse((new WithdrawTypeResource($type))->toArray(request())['is_conected'], 'the part lists another type');
    }
}
