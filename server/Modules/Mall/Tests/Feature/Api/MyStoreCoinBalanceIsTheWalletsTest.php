<?php

namespace Modules\Mall\Tests\Feature\Api;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Http\Resources\MyStoreResource;
use Tests\TestCase;

class MyStoreCoinBalanceIsTheWalletsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        FeatureCalls::flush();

        parent::tearDown();
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'MS-coins', 'uid' => (string) random_int(70000000, 79999999), 'coin_balance' => 111, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function answer(User $user): array
    {
        return (new MyStoreResource($user))->toArray(request())['my_store'];
    }

    public function test_with_the_wallet_the_coins_are_what_the_wallet_says(): void
    {
        FeatureCalls::flush();
        DB::table('app_features')->updateOrInsert(['slug' => 'wallet'], ['name' => 'wallet', 'status' => 1]);
        \App\Support\FeatureSwitch::flush();
        FeatureCalls::register('wallet.coin_balance', 'wallet', fn ($user) => 42);

        $store = $this->answer($this->user());

        $this->assertSame(42, $store['coins_new']);
        $this->assertSame('42', $store['coins']);
        $this->assertArrayHasKey('diamonds', $store);
    }

    public function test_without_the_wallet_the_two_coin_keys_are_not_there_and_the_rest_is(): void
    {
        FeatureCalls::flush();

        $store = $this->answer($this->user());

        $this->assertArrayNotHasKey('coins_new', $store);
        $this->assertArrayNotHasKey('coins', $store);
        $this->assertSame(['id', 'diamonds', 'usd'], array_slice(array_keys($store), 0, 3));
    }
}
