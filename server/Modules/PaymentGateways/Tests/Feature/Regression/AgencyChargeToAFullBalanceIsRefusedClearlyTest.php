<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Exceptions\ReceiverBalanceFull;
use Modules\PaymentGateways\Services\ChargeRepoService;

/**
 * A charge agent sends coins to a user whose balance is one coin under the largest one (BalanceCeilingExceeded, 9e15). The credit is refused by the
 * wallet; the agent must read a clear, translated refusal (not the generic "something went wrong"), and the agency's stock must not be cut.
 * Fixture: a user at ceiling - 1 and an agency with stock.
 */
class AgencyChargeToAFullBalanceIsRefusedClearlyTest extends AgencyRegressionTestCase
{
    private const CEILING = 9_000_000_000_000_000;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('charges')) {
            $this->markTestSkipped('required table `charges` missing in the test DB.');
        }
    }

    private function request(array $data): Request
    {
        $r = new Request();
        $r->merge($data);

        return $r;
    }

    public function test_the_agent_is_refused_with_the_translated_words_and_the_stock_is_not_cut(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 100, 'country_id' => $this->sharedCountryId(),
        ]);
        $receiver = $this->makeUser(['coin_balance' => self::CEILING - 1]);
        Auth::login($owner->fresh());

        try {
            app(ChargeRepoService::class)->chargeAgencyToAnother($owner->fresh(), $this->request(['type' => 'user', 'id' => $receiver->id, 'amount' => 5]));
            $this->fail('a balance past 9e15 was accepted');
        } catch (ReceiverBalanceFull $e) {
            $this->assertSame(__('paymentgateways::api_responses.receiver_balance_full'), $e->getMessage());
            $this->assertStringNotContainsString((string) $receiver->id, $e->getMessage(), 'no id of the receiver in the words');
        }

        $this->assertSame(100, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'the agency stock was not cut');
        $this->assertSame(self::CEILING - 1, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('charges')->where('user_id', $receiver->id)->count(), 'no charge row');
    }

    public function test_the_api_answers_the_refusal_not_the_generic_failure(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $this->insertAgency([
            'app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 100, 'country_id' => $this->sharedCountryId(),
        ]);
        $receiver = $this->makeUser(['coin_balance' => self::CEILING - 1]);

        // charging is switched on (a missing switch reads as stopped: it fails closed)
        \Illuminate\Support\Facades\Cache::flush();
        DB::table('settings')->where('key', 'stop_charge')->delete();
        DB::table('settings')->insert(['key' => 'stop_charge', 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);

        $request = $this->request(['type' => 'user', 'id' => $receiver->id, 'amount' => 5]);
        $request->setUserResolver(fn () => $owner->fresh());
        Auth::login($owner->fresh());

        $res = app(\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class)->chargeFromAgencyToAnother($request);

        $this->assertStringContainsString(json_encode(__('paymentgateways::api_responses.receiver_balance_full'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) $res->getContent());
        $this->assertStringNotContainsString('went wrong', (string) $res->getContent());
    }
}
