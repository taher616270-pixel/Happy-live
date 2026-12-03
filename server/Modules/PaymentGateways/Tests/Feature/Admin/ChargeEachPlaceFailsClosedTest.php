<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Tests\TestCase;

/**
 * Each of the five places of the charge API that read users.earnings_transfer_enabled refuses a user row that does not carry the column
 * (a server without it, a query that did not select it). One test per place, so a place that goes back to `== 1` (null reads as "not
 * blocked") is caught on its own: chargeToUser (sender, receiver), chargeToAgency, and both owner dollar charges.
 */
class ChargeEachPlaceFailsClosedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // a missing stop switch reads as "charging is stopped": the checks under test sit behind it
        DB::table('settings')->updateOrInsert(['key' => 'stop_charge'], ['value' => '0', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function realUser(): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'QA-fady-cs', 'uid' => (string) random_int(10000000, 99999999),
            'email' => 'cs' . uniqid() . '@example.test', 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function hit(string $method, User $user, array $input = [])
    {
        $request = Request::create('/api/x', 'POST', $input);
        $request->setUserResolver(fn () => $user);

        return app(ChargeController::class)->{$method}($request);
    }

    private function open(): User
    {
        return (new User())->forceFill(['earnings_transfer_enabled' => 0]);
    }

    public function test_chargeToUser_refuses_a_sender_without_the_column(): void
    {
        $response = $this->hit('chargeToUser', new User(), ['to_id' => $this->realUser(), 'usd' => 1]);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString(__('paymentgateways::api_responses.freeze_transfer_charger'), $response->getContent());
    }

    public function test_chargeToUser_refuses_a_receiver_without_the_column(): void
    {
        $to = $this->realUser();
        // the receiver is read by User::find(): drop the column from the loaded row, as a server without it would
        \Illuminate\Support\Facades\Event::listen('eloquent.retrieved: ' . User::class, function ($user) {
            $user->offsetUnset('earnings_transfer_enabled');
        });

        $response = $this->hit('chargeToUser', $this->open(), ['to_id' => $to, 'usd' => 1]);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString(__('paymentgateways::api_responses.freeze_transfer_receiver'), $response->getContent());
    }

    public function test_chargeToUser_lets_two_open_users_reach_the_amount_check(): void
    {
        $response = $this->hit('chargeToUser', $this->open(), ['to_id' => $this->realUser(), 'usd' => 0]);

        $this->assertSame(422, $response->getStatusCode(), 'open users go on to the amount check');
    }

    public function test_chargeToAgency_refuses_a_sender_without_the_column(): void
    {
        $response = $this->hit('chargeToAgency', new User(), ['to_id' => 1, 'amount' => 1]);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString(__('paymentgateways::api_responses.freeze_transfer_charger'), $response->getContent());
    }

    public function test_owner_dollar_charge_to_users_refuses_a_user_without_the_column(): void
    {
        $this->assertSame(407, $this->hit('ChargeDollarForOwner_to_users', new User())->getStatusCode());
    }

    public function test_owner_dollar_charge_to_agency_refuses_a_user_without_the_column(): void
    {
        $this->assertSame(407, $this->hit('ChargeDollarForOwner_to_agency', new User())->getStatusCode());
    }
}
