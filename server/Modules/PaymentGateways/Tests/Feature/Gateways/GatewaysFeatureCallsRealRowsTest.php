<?php

namespace Modules\PaymentGateways\Tests\Feature\Gateways;

use App\Models\User;
use Modules\PaymentGateways\Entities\UserPaymentWithdraw;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #1282 (W6 U3): the answer the payment gateways feature gives the base through FeatureCalls ('gateways.connected_withdraw_methods')
 * comes from the REAL PaymentServiceProvider (no flush, no fake) over real rows, and equal
 * what WithdrawTypeResource computed itself before the move.
 */
class GatewaysFeatureCallsRealRowsTest extends TestCase
{
    use DatabaseTransactions;

    private const NOT_REGISTERED = 'NOT-REGISTERED';

    private function withdrawType(string $name): int
    {
        return DB::table('payment_withdraw_types')->insertGetId([
            'name' => $name, 'min_value' => 1, 'exchange_rate' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function connect(int $userId, int $typeId): void
    {
        DB::table('user_payment_withdraws')->insert([
            'user_id' => $userId, 'payment_withdraw_type_id' => $typeId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_gateways_feature_owns_both_names(): void
    {
        $this->assertFalse(FeatureCalls::has('gateways.coin_titles'), 'nobody asks for it any more (RechargeCoinsReportResource reads CoinPackageCatalog): no registration without a reader');
        $this->assertSame('payment_gateways', \App\Support\UserPayload::registered()['connected_withdraw_methods'] ?? null);
    }

    public function test_connected_withdraw_methods_are_only_this_users_type_ids_in_row_order(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $none = User::factory()->create();
        $t1 = $this->withdrawType('u3-bank');
        $t2 = $this->withdrawType('u3-wallet');
        $t3 = $this->withdrawType('u3-cash');

        $this->connect($me->id, $t2);
        $this->connect($other->id, $t3);
        $this->connect($me->id, $t1);

        $resource = new \Illuminate\Http\Resources\Json\JsonResource(null);
        $answer = \App\Support\UserPayload::value($resource, 'connected_withdraw_methods', $me, self::NOT_REGISTERED);

        $legacy = UserPaymentWithdraw::where('user_id', $me->id)->pluck('payment_withdraw_type_id')->toArray();
        $this->assertSame($legacy, $answer, 'the same list WithdrawTypeResource built itself');
        $this->assertSame([$t2, $t1], $answer, "only my two, in row order; the other user's {$t3} is not mine");
        $this->assertSame([], \App\Support\UserPayload::value($resource, 'connected_withdraw_methods', $none, self::NOT_REGISTERED));
    }
}
