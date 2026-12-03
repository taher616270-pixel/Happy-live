<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\PaymentGateways\Services\ChargeRepoService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A shipping agency's owner moves coins to a user or to another agency (ChargeRepoService::chargeAgencyToAnother). The amount
 * came from the request: the agency was debited `(int) $amount` while the receiver was credited the raw figure, so 0.6 took
 * 0 coins and gave 1, and 2.5 took 2 and gave 3 - coins minted by any agency owner, without limit (#620/#622 review).
 * One whole number is judged before any lock and is the only number used afterwards.
 */
class AgencyToAnotherChargeAmountTest extends RegressionTestCase
{
    private function owner(): User
    {
        return User::factory()->create();
    }

    private function agency(User $owner, int $coins): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 2, 'owner_id' => 0, 'app_owner_id' => $owner->id, 'name' => 'AA620-' . uniqid(),
            'coins' => $coins, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function state(int ...$agencies): array
    {
        return array_map(fn ($id) => (int) DB::table('agencies')->where('id', $id)->value('coins'), $agencies);
    }

    private function coinBalance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function charges(): int
    {
        return DB::table('charges')->where('charger_type', 'agency')->count();
    }

    private function send(User $owner, array $payload): string
    {
        try {
            app(ChargeRepoService::class)->chargeAgencyToAnother($owner, new Request($payload));

            return 'ok';
        } catch (\Throwable $e) {
            return 'refused';
        }
    }

    /** @return array<string, array{0: mixed}> */
    public static function badAmounts(): array
    {
        return [
            'fraction 0.6' => ['0.6'],
            'fraction 2.5' => ['2.5'],
            'float 2.5' => [2.5],
            'text' => ['abc'],
            'leading space' => [' 5'],
            'plus sign' => ['+5'],
            'exponent' => ['1e3'],
            'zero' => ['0'],
            'negative' => ['-3'],
            'hex' => ['0x10'],
            'above the ceiling' => ['9000000000000001'],
            'seventeen digits' => ['10000000000000000'],
            'array' => [[5]],
        ];
    }

    /** @dataProvider badAmounts */
    public function test_a_malformed_amount_to_a_user_changes_no_balance(mixed $amount): void
    {
        $owner = $this->owner();
        $receiver = $this->owner();
        DB::table('users')->where('id', $receiver->id)->update(['coin_balance' => 0]);
        $agency = $this->agency($owner, 1000);

        $this->assertSame('refused', $this->send($owner, ['type' => 'user', 'id' => $receiver->id, 'amount' => $amount]));

        $this->assertSame([1000], $this->state($agency));
        $this->assertSame(0, $this->coinBalance($receiver->id));
        $this->assertSame(0, $this->charges());
    }

    /** @dataProvider badAmounts */
    public function test_a_malformed_amount_to_another_agency_changes_no_balance(mixed $amount): void
    {
        $owner = $this->owner();
        $agency = $this->agency($owner, 1000);
        $target = $this->agency($this->owner(), 5);

        $this->assertSame('refused', $this->send($owner, ['type' => 'agency', 'id' => $target, 'amount' => $amount]));

        $this->assertSame([1000, 5], $this->state($agency, $target));
        $this->assertSame(0, $this->charges());
    }

    public function test_control_a_whole_amount_moves_exactly_that_many_coins_both_ways(): void
    {
        $owner = $this->owner();
        $receiver = $this->owner();
        DB::table('users')->where('id', $receiver->id)->update(['coin_balance' => 0]);
        $agency = $this->agency($owner, 1000);
        $target = $this->agency($this->owner(), 5);

        $this->assertSame('ok', $this->send($owner, ['type' => 'user', 'id' => $receiver->id, 'amount' => '7']));
        $this->assertSame('ok', $this->send($owner, ['type' => 'agency', 'id' => $target, 'amount' => 11]));

        $this->assertSame([1000 - 7 - 11, 5 + 11], $this->state($agency, $target));
        $this->assertSame(7, $this->coinBalance($receiver->id));
    }

    public function test_the_ceiling_holds_even_for_an_agency_that_could_pay_it(): void
    {
        $owner = $this->owner();
        $receiver = $this->owner();
        DB::table('users')->where('id', $receiver->id)->update(['coin_balance' => 0]);
        $agency = $this->agency($owner, 9100000000000000);

        $this->assertSame('refused', $this->send($owner, ['type' => 'user', 'id' => $receiver->id, 'amount' => '9000000000000001']));

        $this->assertSame([9100000000000000], $this->state($agency));
        $this->assertSame(0, $this->coinBalance($receiver->id));
    }

    /** @dataProvider badAmounts */
    public function test_send_money_with_a_malformed_amount_changes_no_balance(mixed $amount): void
    {
        $sender = $this->owner();
        DB::table('users')->where('id', $sender->id)->update(['coin_balance' => 1000]);
        $receiver = $this->owner();
        DB::table('users')->where('id', $receiver->id)->update(['coin_balance' => 0]);
        $agency = $this->agency($sender, 1000); // the send spends the agency coins (owner 2026-11-21): enough of them, so the amount is the reason

        try {
            app(ChargeRepoService::class)->sendMoney($sender->fresh(), (string) $receiver->id, $amount);
            $result = 'accepted';
        } catch (\Throwable) {
            $result = 'refused';
        }

        $this->assertSame('refused', $result);
        $this->assertSame(1000, $this->coinBalance($sender->id));
        $this->assertSame([1000], $this->state($agency));
        $this->assertSame(0, $this->coinBalance($receiver->id));
        $this->assertSame(0, $this->charges());
    }

    public function test_send_money_ceiling_holds_for_a_sender_who_could_pay_it(): void
    {
        $sender = $this->owner();
        DB::table('users')->where('id', $sender->id)->update(['coin_balance' => 9100000000000000]);
        $receiver = $this->owner();
        DB::table('users')->where('id', $receiver->id)->update(['coin_balance' => 0]);
        $agency = $this->agency($sender, 9100000000000000);

        try {
            app(ChargeRepoService::class)->sendMoney($sender->fresh(), (string) $receiver->id, '9000000000000001');
            $result = 'accepted';
        } catch (\Throwable $e) {
            $result = $e->getMessage();
        }

        $this->assertSame(__('paymentgateways::api_responses.invalid_amount'), $result, 'it was refused (or accepted) for another reason than the ceiling');
        $this->assertSame(9100000000000000, $this->coinBalance($sender->id));
        $this->assertSame([9100000000000000], $this->state($agency));
        $this->assertSame(0, $this->coinBalance($receiver->id));
    }

    public function test_send_money_with_a_whole_amount_moves_exactly_that_many_coins(): void
    {
        $sender = $this->owner();
        DB::table('users')->where('id', $sender->id)->update(['coin_balance' => 1000]);
        $receiver = $this->owner();
        DB::table('users')->where('id', $receiver->id)->update(['coin_balance' => 0]);
        $agency = $this->agency($sender, 1000);

        $this->actingAs($sender);
        app(ChargeRepoService::class)->sendMoney($sender->fresh(), (string) $receiver->id, '25');

        $this->assertSame([975], $this->state($agency), 'the agency coins pay');
        $this->assertSame(1000, $this->coinBalance($sender->id), 'the owner' . ' own coins do not');
        $this->assertSame(25, $this->coinBalance($receiver->id));
    }

    public function test_the_amount_is_one_int_in_every_site_of_the_flow(): void
    {
        $source = (string) file_get_contents(base_path('Modules/PaymentGateways/Services/ChargeRepoService.php'));
        $flow = substr($source, (int) strpos($source, 'public function chargeAgencyToAnother'));

        $this->assertStringContainsString('$amountInt = (int) $rawAmount;', $flow);
        $this->assertSame(1, preg_match('/private function processUserCharge\(\$authAgency, \$receiver, int \$amount, int \$actionUserId\)/', $flow), 'the credit site takes the whole number');
        $this->assertSame(1, preg_match('/private function processAgencyCharge\(\$authAgency, \$chargeAgency, int \$amount\)/', $flow));
        $afterGuard = substr($flow, (int) strpos($flow, '$amountInt = (int) $rawAmount;'));
        $this->assertStringNotContainsString('$request->amount', $afterGuard, 'a site reads the raw request amount again');
    }
}
