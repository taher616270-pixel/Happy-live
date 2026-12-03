<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\AgencyWithdrawMethod;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;
use Modules\PaymentGateways\Services\AgencyWithdrawService;
use Modules\PaymentGateways\Tests\Support\ChargeAgencyFixtures;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A charging agency takes coins out inside the payment gateways feature alone (owner 2026-11-18): the coins are held in agencies.pending_coins by the one
 * balance engine, the dollars are coins / N less the method commission, and the admin settles the hold once: approved takes it, rejected gives it back.
 */
final class AgencyWithdrawFlowTest extends RegressionTestCase
{
    use ChargeAgencyFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        // the one coin price N of the wallet: 1000 coins in a dollar
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                return 1000;
            }
        });
    }

    private function method(string $fee = '10', string $min = '1', ?string $max = null, bool $withField = true): AgencyWithdrawMethod
    {
        $method = AgencyWithdrawMethod::create(['name' => 'Bank ' . uniqid(), 'fee_percent' => $fee, 'min_amount' => $min, 'max_amount' => $max, 'status' => 1]);
        if ($withField) {
            $method->fields()->create(['name' => 'Account', 'type' => 'text', 'required' => true]);
        }

        return $method->load('fields');
    }

    private function ask(\App\Models\User $owner, AgencyWithdrawMethod $m, mixed $coins, ?array $fields = null, ?string $key = null): \Illuminate\Testing\TestResponse
    {
        $fieldId = $m->fields->first()?->id;
        $body = ['coins' => $coins, 'method_id' => $m->id, 'fields' => $fields ?? ($fieldId ? [$fieldId => 'ACC-1'] : [])];
        $request = $this->actingToken($owner);

        return ($key !== null ? $request->withHeader('Idempotency-Key', $key) : $request)->postJson('/api/agencies/withdraw/requests', $body);
    }

    public function test_the_overview_says_what_can_be_asked_for_what_is_held_and_what_the_agency_has(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(10_000_000);
        DB::table('agencies')->where('id', $agencyId)->update(['pending_coins' => 4_000_000]);

        $o = $this->actingToken($owner)->getJson('/api/agencies/withdraw/overview')->assertOk()->json('data');

        $this->assertSame('6000000', $o['available']);
        $this->assertSame('4000000', $o['held']);
        $this->assertSame('10000000', $o['balance'], 'what a transfer can spend is the agency coins, held or not');
        $this->assertSame('1000', $o['rate']);
    }

    public function test_the_methods_carry_their_limits_in_coins_at_the_coin_price(): void
    {
        [$owner] = $this->agencyOwner(1000);
        $this->method('0', '5.50', '20');

        $m = $this->actingToken($owner)->getJson('/api/agencies/withdraw/methods')->assertOk()->json('data.0');

        $this->assertSame('5500', $m['min_coins'], '5.50 USD at 1000 coins a dollar');
        $this->assertSame('20000', $m['max_coins']);
    }

    public function test_the_quote_is_coins_over_the_coin_price_less_the_commission(): void
    {
        [$owner] = $this->agencyOwner(10_000_000);
        $m = $this->method('10', '1');

        $q = $this->actingToken($owner)->postJson('/api/agencies/withdraw/quote', ['coins' => '5000000', 'method_id' => $m->id])->assertOk()->json('data');

        $this->assertSame('5000.0000', $q['usd']);
        $this->assertSame('500.0000', $q['fee']);
        $this->assertSame('4500.0000', $q['net']);
        $this->assertSame('1000', $q['rate']);
    }

    public function test_a_request_holds_the_coins_and_stores_the_figures(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(10_000_000);
        $m = $this->method();

        $this->ask($owner, $m, '5000000', null, 'w1')->assertStatus(201);

        $this->assertSame(10_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'not spent yet');
        $this->assertSame(5_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'));
        $row = AgencyWithdrawRequest::firstOrFail();
        $this->assertSame('4500.0000', (string) $row->net);
        $this->assertSame(['Account' => 'ACC-1'], $row->fields);
        $this->ask($owner, $m, '5000000', null, 'w1')->assertStatus(201);
        $this->assertSame(1, AgencyWithdrawRequest::count());
        $this->assertSame(5_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'), 'the retry held nothing more');
    }

    public function test_more_than_the_available_coins_is_refused_and_holds_nothing(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(3_000_000);
        $m = $this->method();

        $this->ask($owner, $m, '3000001')->assertStatus(422);
        $this->ask($owner, $m, '2000000')->assertStatus(201);
        $this->ask($owner, $m, '1000001')->assertStatus(422);

        $this->assertSame(2_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'));
        $this->assertSame(1, AgencyWithdrawRequest::count());
    }

    public function test_one_request_cannot_ask_for_more_than_the_ceiling_even_when_the_agency_holds_it(): void
    {
        $ceiling = \Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::OWNER_TOP_UP_MAX_COINS;
        [$owner, $agencyId] = $this->agencyOwner($ceiling);
        $m = $this->method('0', '1');

        // 9e15 + 1 is a 16-digit whole number: it passes the shape and is stopped by the ceiling, on the quote and on the request
        $this->actingToken($owner)->postJson('/api/agencies/withdraw/quote', ['coins' => (string) ($ceiling + 1), 'method_id' => $m->id])->assertStatus(422);
        $this->ask($owner, $m, (string) ($ceiling + 1))->assertStatus(422);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'));

        $this->ask($owner, $m, (string) $ceiling)->assertStatus(201);
        $this->assertSame($ceiling, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'), 'exactly the ceiling is allowed');
    }

    public function test_the_minimum_the_maximum_a_missing_field_and_bad_amounts_are_refused(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(100_000_000);
        $m = $this->method('0', '5', '20');

        $this->ask($owner, $m, '4000')->assertStatus(422);
        $this->ask($owner, $m, '21000')->assertStatus(422);
        $this->ask($owner, $m, '10000', [])->assertStatus(422);
        foreach (['0', '-5', '1.5', '1e3', 'abc', '99999999999999999'] as $bad) {
            $this->ask($owner, $m, $bad)->assertStatus(422);
        }

        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'));
        $this->assertSame(0, AgencyWithdrawRequest::count());
    }

    public function test_a_frozen_or_foreign_account_cannot_withdraw(): void
    {
        [$frozen] = $this->agencyOwner(10_000_000, ['is_frozen' => 1]);
        $stranger = $this->makeUser();
        $m = $this->method();

        $this->ask($frozen, $m, '1000000')->assertStatus(403);
        $this->assertContains($this->ask($stranger, $m, '1000000')->getStatusCode(), [403, 404], 'a stranger is stopped');
        $this->assertSame(0, AgencyWithdrawRequest::count());
    }

    public function test_the_approval_takes_the_hold_once_and_writes_its_ledger_row(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(10_000_000);
        $this->ask($owner, $this->method(), '4000000')->assertStatus(201);
        $id = (int) AgencyWithdrawRequest::value('id');
        $service = app(AgencyWithdrawService::class);

        $service->decide($id, true, 77);

        $this->assertSame(6_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'));
        $charge = DB::table('charges')->where('user_id', $agencyId)->where('admin_note', 'withdraw #' . $id)->first();
        $this->assertSame(-4_000_000, (int) $charge->amount);
        $this->assertSame(10_000_000, (int) $charge->balance_before);

        try {
            $service->decide($id, true, 77);
            $this->fail('a second approval must be refused');
        } catch (AgencyRequestRefused $e) {
            $this->assertSame('already_decided', $e->reason);
        }
        $this->assertSame(6_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'taken once');
    }

    public function test_two_presses_with_models_read_before_either_take_or_give_back_the_hold_once(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(10_000_000);
        $this->ask($owner, $this->method(), '4000000')->assertStatus(201);
        $id = (int) AgencyWithdrawRequest::value('id');
        $stale1 = AgencyWithdrawRequest::find($id);
        $stale2 = AgencyWithdrawRequest::find($id);
        $service = app(AgencyWithdrawService::class);

        // an approval and a rejection at once: the first one wins, the second is refused, the hold is settled once
        $service->decide((int) $stale1->id, true, 77);
        try {
            $service->decide((int) $stale2->id, false, 78, 'too late');
            $this->fail('the second press must be refused');
        } catch (AgencyRequestRefused $e) {
            $this->assertSame('already_decided', $e->reason);
        }

        $this->assertSame(6_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'taken once');
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'));
        $this->assertSame(1, DB::table('charges')->where('user_id', $agencyId)->where('admin_note', 'withdraw #' . $id)->count());
        $this->assertSame(AgencyWithdrawRequest::APPROVED, AgencyWithdrawRequest::findOrFail($id)->status);
    }

    public function test_the_rejection_gives_the_hold_back_and_cannot_be_approved_after(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(10_000_000);
        $this->ask($owner, $this->method(), '4000000')->assertStatus(201);
        $id = (int) AgencyWithdrawRequest::value('id');
        $service = app(AgencyWithdrawService::class);

        $row = $service->decide($id, false, 77, 'wrong account');

        $this->assertSame(AgencyWithdrawRequest::REJECTED, $row->status);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('pending_coins'));
        $this->assertSame(10_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->expectException(AgencyRequestRefused::class);
        $service->decide($id, true, 77);
    }

    public function test_an_approval_whose_hold_is_gone_is_refused_and_stays_pending(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(10_000_000);
        $this->ask($owner, $this->method(), '4000000')->assertStatus(201);
        $id = (int) AgencyWithdrawRequest::value('id');
        DB::table('agencies')->where('id', $agencyId)->update(['pending_coins' => 0]);

        try {
            app(AgencyWithdrawService::class)->decide($id, true, 77);
            $this->fail('the hold is short');
        } catch (AgencyRequestRefused $e) {
            $this->assertSame('pot_short', $e->reason);
        }

        $this->assertSame(AgencyWithdrawRequest::PENDING, AgencyWithdrawRequest::findOrFail($id)->status);
        $this->assertSame(10_000_000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
    }
}
