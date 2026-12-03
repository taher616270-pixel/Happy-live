<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * `wallet.has_charged` (user): true only after coins that came for real money (a paid gateway order, a shipping agency's charge).
 * A gift, a reward, a test purchase, a place's earnings turned to coins and an admin's charge never count, so a "first top-up" badge
 * shows for them still.
 */
class HasChargedCallTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'hc-' . uniqid(), 'uid' => 'HC' . random_int(100000, 999999), 'coin_balance' => 0, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function has(User $u): bool
    {
        return FeatureCalls::call('wallet.has_charged', null, $u);
    }

    public function test_the_wallet_answers_the_call(): void
    {
        $this->assertSame('wallet', FeatureCalls::registered()['wallet.has_charged'] ?? null);
    }

    public function test_a_user_with_no_ledger_line_has_not_charged(): void
    {
        $this->assertFalse($this->has($this->user()));
    }

    /** @return array<string, array{0: CoinLogType, 1: ?string}> */
    public static function notCharges(): array
    {
        return [
            'a gift' => [UserCoinLogType::GIFT, null],
            'a reward' => [UserCoinLogType::DAILY_GIFT, null],
            'an admin charge' => [UserCoinLogType::ADMIN_CHARGES, null],
            'an admin reward' => [UserCoinLogType::ADMIN_REWARD, null],
            'an admin correction' => [UserCoinLogType::ADMIN_ADJUSTMENT, null],
            'a test purchase' => [UserCoinLogType::TEST_PURCHASE, null],
            'another feature minting under the agency type' => [UserCoinLogType::APP_CHARGE, 'some-feature'],
        ];
    }

    /** @dataProvider notCharges */
    public function test_what_is_not_money_in_does_not_count(CoinLogType $type, ?string $item): void
    {
        $u = $this->user();
        CoinCredit::credit($u, 100, $type, $item);

        $this->assertFalse($this->has($u));
    }

    /** @return array<string, array{0: CoinLogType, 1: ?string}> */
    public static function charges(): array
    {
        return [
            'a paid gateway order' => [UserCoinLogType::PAYMENT, null],
            'a Google Play purchase' => [UserCoinLogType::GOOGLE_PAY, null],
            'a charge by a shipping agency' => [UserCoinLogType::APP_CHARGE, null],
            'a charge the agent paid in dollars' => [UserCoinLogType::APP_CHARGE, 'usd-charge'],
        ];
    }

    /** @dataProvider charges */
    public function test_real_money_in_counts(CoinLogType $type, ?string $item): void
    {
        $u = $this->user();
        CoinCredit::credit($u, 100, $type, $item);

        $this->assertTrue($this->has($u));
    }

    /** @return array<string, array{0: int}> */
    public static function emptyAmounts(): array
    {
        return ['zero' => [0], 'negative' => [-50]];
    }

    /** @dataProvider emptyAmounts */
    public function test_a_payment_line_with_no_coins_in_is_not_a_charge(int $amount): void
    {
        $u = $this->user();
        DB::table('user_coin_logs')->insert([
            'user_id' => $u->id, 'type' => UserCoinLogType::PAYMENT->value, 'sub_type' => 'wl', 'amount' => $amount, 'amount_before' => 0, 'helper_amount' => 0,
            'from_date' => now(), 'to_date' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertFalse($this->has($u));
    }

    public function test_another_users_charge_is_not_mine(): void
    {
        $other = $this->user();
        $mine = $this->user();
        CoinCredit::credit($other, 100, UserCoinLogType::PAYMENT);
        CoinCredit::credit($mine, 100, UserCoinLogType::GIFT);

        $this->assertFalse($this->has($mine));
        $this->assertTrue($this->has($other));
    }

    public function test_my_store_carries_it_and_the_total_charged_counter_is_not_the_source(): void
    {
        if (! class_exists(\Modules\Mall\Http\Resources\MyStoreResource::class)) {
            $this->markTestSkipped('needs the store (a feature that is not installed here)');
        }
        $u = $this->user();
        // the counter an admin charge also moves: it must not make the badge disappear
        DB::table('users')->where('id', $u->id)->update(['total_charge_coins' => 500]);
        $u = $u->fresh();

        $store = (new \Modules\Mall\Http\Resources\MyStoreResource($u))->toArray(request())['my_store'];
        $this->assertArrayHasKey('has_charged', $store);
        $this->assertFalse($store['has_charged']);

        CoinCredit::credit($u, 100, UserCoinLogType::PAYMENT);
        $store = (new \Modules\Mall\Http\Resources\MyStoreResource($u->fresh()))->toArray(request())['my_store'];
        $this->assertTrue($store['has_charged']);
    }
}
