<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;
use Modules\PaymentGateways\Services\AgencyTopupService;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Modules\PaymentGateways\Tests\Support\ChargeAgencyFixtures;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A charging agency tops its balance up by a transfer the admin approves (owner 2026-11-18): the receipt is required, the request keeps the figures the agent
 * saw, the approval adds the coins once and writes its ledger row in the same transaction, and no coin arrives by itself.
 */
final class AgencyTopupFlowTest extends RegressionTestCase
{
    use ChargeAgencyFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function ask(\App\Models\User $owner, int $coinId, ?string $receipt = null, ?string $key = null): \Illuminate\Testing\TestResponse
    {
        $request = $this->actingToken($owner);
        if ($key !== null) {
            $request = $request->withHeader('Idempotency-Key', $key);
        }

        return $request->postJson('/api/agencies/topup/requests', ['coin_id' => $coinId, 'receipt' => $receipt ?? $this->receipt()]);
    }

    public function test_the_price_after_the_discount_is_worked_out_and_shown(): void
    {
        [$owner] = $this->agencyOwner();
        [$gateway, $coin] = $this->transferMethod('500', 1000000, '10');
        Coin::create(['usd' => '9.99', 'coin' => 5, 'status' => 1, 'payment_gateway_id' => $gateway->id, 'discount_percent' => '33.33']);

        $rows = $this->actingToken($owner)->getJson('/api/agencies/topup/methods/' . $gateway->id . '/products')->assertOk()->json('data');

        $this->assertSame('450.00', $rows[0]['usd_due']);
        $this->assertSame('500.00', $rows[0]['usd']);
        $this->assertSame('10.00', $rows[0]['discount_percent']);
        $this->assertSame('6.66', $rows[1]['usd_due'], 'rounded to the cent, never a coin price from a dollar');
    }

    public function test_only_open_manual_transfers_are_offered_and_an_automatic_gateway_is_not(): void
    {
        [$owner] = $this->agencyOwner();
        [$open] = $this->transferMethod();
        [$closed] = $this->transferMethod(status: 0);
        \Modules\PaymentGateways\Entities\PaymentCoin::create(['type' => 'strip', 'package_type' => 'shipping_agency', 'title' => 'S', 'status' => 1]);

        $ids = collect($this->actingToken($owner)->getJson('/api/agencies/topup/methods')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$open->id], $ids);
        $this->assertNotContains($closed->id, $ids);
    }

    public function test_a_request_needs_a_receipt_that_this_server_stored(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();

        $this->ask($owner, $coin->id, 'agency-topup/missing.png')->assertStatus(422);
        $this->ask($owner, $coin->id, '../etc/passwd')->assertStatus(422);
        $this->ask($owner, $coin->id, 'agency-topup/a.exe')->assertStatus(422);
        Storage::disk('public')->put('agency-topup/big.png', str_repeat('x', AgencyTopupService::RECEIPT_MAX_BYTES + 1));
        $this->ask($owner, $coin->id, 'agency-topup/big.png')->assertStatus(422);
        $this->actingToken($owner)->postJson('/api/agencies/topup/requests', ['coin_id' => $coin->id])->assertStatus(422);
        $this->assertSame(0, AgencyTopupRequest::count());
    }

    public function test_my_requests_name_their_method_and_give_the_receipt_url(): void
    {
        [$owner] = $this->agencyOwner();
        [$gateway, $coin] = $this->transferMethod();
        $this->ask($owner, $coin->id)->assertStatus(201);

        $row = $this->actingToken($owner)->getJson('/api/agencies/topup/requests')->assertOk()->json('data.0');

        $this->assertSame($gateway->title, $row['method']);
        $this->assertStringContainsString('agency-topup/', $row['receipt_url']);
    }

    public function test_the_request_keeps_what_the_agent_saw_and_is_pending(): void
    {
        [$owner, $agencyId] = $this->agencyOwner();
        [, $coin] = $this->transferMethod('500', 1000000, '10');

        $this->ask($owner, $coin->id)->assertStatus(201);
        $coin->update(['usd' => '900', 'coin' => 5]);

        $row = AgencyTopupRequest::firstOrFail();
        $this->assertSame(AgencyTopupRequest::PENDING, $row->status);
        $this->assertSame(1000000, (int) $row->coins);
        $this->assertSame('450.0000', (string) $row->usd_due);
        $this->assertSame($agencyId, (int) $row->agency_id);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'no coin arrives by itself');
    }

    public function test_one_receipt_proves_one_transfer_and_a_retry_with_the_key_is_one_request(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        $receipt = $this->receipt();

        $this->ask($owner, $coin->id, $receipt, 'k1')->assertStatus(201);
        $this->ask($owner, $coin->id, $receipt, 'k1')->assertStatus(201);
        $this->assertSame(1, AgencyTopupRequest::count(), 'the same key is the same request');
        $this->ask($owner, $coin->id, $receipt, 'k2')->assertStatus(409);
        $this->assertSame(1, AgencyTopupRequest::count());
    }

    public function test_the_same_key_pressed_at_once_is_a_duplicate_reply_not_a_server_error(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        $receipt = $this->receipt();
        $agentId = $owner->id;
        // the other press commits between this press's first look and its transaction: right after the agency row is locked, the competitor's row appears
        $planted = false;
        DB::listen(function ($q) use (&$planted, $agentId, $coin, $receipt) {
            if (! $planted && str_contains(strtolower($q->sql), 'from `agencies`') && str_contains(strtolower($q->sql), 'for update')) {
                $planted = true;
                DB::table('f_payment_gateways__agency_topup_requests')->insert([
                    'agency_id' => (int) DB::table('agencies')->where('app_owner_id', $agentId)->value('id'), 'requester_id' => $agentId, 'gateway_id' => $coin->payment_gateway_id,
                    'coin_id' => $coin->id, 'coins' => 5, 'usd' => '1', 'usd_due' => '1', 'receipt_path' => $receipt, 'status' => 'pending', 'idempotency_key' => 'twin', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->ask($owner, $coin->id, $receipt, 'twin')->assertStatus(201);

        $this->assertTrue($planted, 'the competitor was planted');
        $this->assertSame(1, AgencyTopupRequest::count(), 'one request: the one the twin press made');
    }

    public function test_a_receipt_is_checked_by_its_bytes_not_by_its_name(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();

        Storage::disk('public')->put('agency-topup/page.png', '<html><script>alert(1)</script></html>');
        $this->ask($owner, $coin->id, 'agency-topup/page.png')->assertStatus(422);
        Storage::disk('public')->put('agency-topup/script.jpg', "<?php echo 1;");
        $this->ask($owner, $coin->id, 'agency-topup/script.jpg')->assertStatus(422);
        $this->assertSame(0, AgencyTopupRequest::count());
    }

    public function test_a_jpeg_receipt_is_accepted_by_its_bytes(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        Storage::disk('public')->put('agency-topup/real.jpg', "\xFF\xD8\xFF\xE0" . str_repeat('x', 50));

        $this->ask($owner, $coin->id, 'agency-topup/real.jpg')->assertStatus(201);
    }

    public function test_a_webp_receipt_is_accepted_by_its_bytes(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        Storage::disk('public')->put('agency-topup/real.webp', "RIFF\x10\x00\x00\x00WEBPVP8 ");

        $this->ask($owner, $coin->id, 'agency-topup/real.webp')->assertStatus(201);
    }

    public function test_a_riff_file_that_is_not_webp_is_refused_whatever_its_name(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        Storage::disk('public')->put('agency-topup/sound.png', "RIFF\x10\x00\x00\x00WAVEfmt ");

        $this->ask($owner, $coin->id, 'agency-topup/sound.png')->assertStatus(422);
        $this->assertSame(0, AgencyTopupRequest::count());
    }

    public function test_the_products_list_shows_a_price_above_the_float_range_by_its_exact_digits(): void
    {
        [$owner] = $this->agencyOwner();
        [$gateway] = $this->transferMethod('9007199254740993.1234', 5);

        $rows = $this->actingToken($owner)->getJson('/api/agencies/topup/methods/' . $gateway->id . '/products')->assertOk()->json('data');

        $this->assertSame('9007199254740993.12', $rows[0]['usd'], 'a float would have shown ...992.xx');
    }

    public function test_the_price_after_the_discount_of_a_price_above_the_float_range_is_worked_out_from_its_exact_digits(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod('9007199254740993.1234', 5);

        $this->ask($owner, $coin->id)->assertStatus(201);

        $this->assertSame('9007199254740993.1200', (string) AgencyTopupRequest::firstOrFail()->usd_due);
    }

    public function test_the_same_key_pressed_at_once_with_another_receipt_is_a_duplicate_reply_not_a_server_error(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        $mine = $this->receipt();
        $theirs = 'agency-topup/the-twin-' . uniqid() . '.png';
        $agentId = $owner->id;
        $planted = false;
        DB::listen(function ($q) use (&$planted, $agentId, $coin, $theirs) {
            if (! $planted && str_contains(strtolower($q->sql), 'from `agencies`') && str_contains(strtolower($q->sql), 'for update')) {
                $planted = true;
                DB::table('f_payment_gateways__agency_topup_requests')->insert([
                    'agency_id' => (int) DB::table('agencies')->where('app_owner_id', $agentId)->value('id'), 'requester_id' => $agentId, 'gateway_id' => $coin->payment_gateway_id,
                    'coin_id' => $coin->id, 'coins' => 5, 'usd' => '1', 'usd_due' => '1', 'receipt_path' => $theirs, 'status' => 'pending', 'idempotency_key' => 'twin2', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->ask($owner, $coin->id, $mine, 'twin2')->assertStatus(201);

        $this->assertTrue($planted);
        $this->assertSame(1, AgencyTopupRequest::count());
        $this->assertSame($theirs, AgencyTopupRequest::firstOrFail()->receipt_path, 'the reply is the first press\'s request');
    }

    public function test_a_price_above_the_float_range_reaches_the_request_as_its_exact_digits(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod('9007199254740993.1234', 5);

        $this->ask($owner, $coin->id)->assertStatus(201);

        $this->assertSame('9007199254740993.1234', (string) AgencyTopupRequest::firstOrFail()->usd, 'a float cast would have printed ...992');
    }

    public function test_the_pending_limit_is_five_by_default(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();

        for ($i = 0; $i < 5; $i++) {
            $this->ask($owner, $coin->id)->assertStatus(201);
        }
        $this->ask($owner, $coin->id)->assertStatus(429);
        $this->assertSame(5, AgencyTopupRequest::count());
    }

    public function test_a_frozen_or_foreign_account_cannot_ask(): void
    {
        [$frozen] = $this->agencyOwner(0, ['is_frozen' => 1]);
        $stranger = $this->makeUser();
        [, $coin] = $this->transferMethod();

        $this->ask($frozen, $coin->id)->assertStatus(403);
        $this->assertContains($this->ask($stranger, $coin->id)->getStatusCode(), [403, 404], 'a stranger is stopped');
        $this->assertSame(0, AgencyTopupRequest::count());
    }

    public function test_the_agent_is_told_the_verdict_by_the_declared_event_after_it_committed(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true);
        foreach (\App\Services\Notifications\NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'payment_gateways') as $type) {
            \App\Services\Notifications\NotificationTemplates::plant($type, 'payment_gateways');
        }
        [$owner] = $this->agencyOwner(0);
        [, $coin] = $this->transferMethod('500', 1000, '10');
        $this->ask($owner, $coin->id)->assertStatus(201);
        $this->assertSame(0, DB::table('official_messages')->where('user_id', $owner->id)->count());

        app(AgencyTopupService::class)->decide((int) AgencyTopupRequest::value('id'), true, 77);

        $this->assertSame(1, DB::table('official_messages')->where('user_id', $owner->id)->count(), 'the approval was told to the agent');
    }

    public function test_the_approval_adds_the_coins_once_with_its_ledger_row(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(250);
        [, $coin] = $this->transferMethod('500', 1000000, '10');
        $this->ask($owner, $coin->id)->assertStatus(201);
        $id = (int) AgencyTopupRequest::value('id');

        $row = app(AgencyTopupService::class)->decide($id, true, 77);

        $this->assertSame(AgencyTopupRequest::APPROVED, $row->status);
        $this->assertSame(1000250, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $charge = DB::table('charges')->where('id', $row->ledger_charge_id)->first();
        $this->assertSame(1000000, (int) $charge->amount);
        $this->assertSame(250, (int) $charge->balance_before);
        $this->assertSame(1000250, (int) $charge->balance_after);

        try {
            app(AgencyTopupService::class)->decide($id, true, 77);
            $this->fail('a second approval must be refused');
        } catch (AgencyRequestRefused $e) {
            $this->assertSame('already_decided', $e->reason);
        }
        $this->assertSame(1000250, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'credited once');
        $this->assertSame(1, DB::table('charges')->where('user_type', 'agency')->where('user_id', $agencyId)->count());
    }

    public function test_two_presses_with_models_read_before_either_credit_once_and_write_one_ledger_row(): void
    {
        [$owner, $agencyId] = $this->agencyOwner(0);
        [, $coin] = $this->transferMethod('5', 1000);
        $this->ask($owner, $coin->id)->assertStatus(201);
        $id = (int) AgencyTopupRequest::value('id');
        // both presses hold the request as it was before the first: what a race gives the second one
        $stale1 = AgencyTopupRequest::find($id);
        $stale2 = AgencyTopupRequest::find($id);
        $service = app(AgencyTopupService::class);

        $service->decide((int) $stale1->id, true, 77);
        try {
            $service->decide((int) $stale2->id, true, 78);
            $this->fail('the second press must be refused');
        } catch (AgencyRequestRefused $e) {
            $this->assertSame('already_decided', $e->reason);
        }

        $this->assertSame(1000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'the coins came once');
        $this->assertSame(1, DB::table('charges')->where('user_type', 'agency')->where('user_id', $agencyId)->count(), 'one ledger row');
        $this->assertSame(77, (int) AgencyTopupRequest::findOrFail($id)->decided_by, 'the first press decided it');
    }

    public function test_a_rejection_needs_a_reason_moves_nothing_and_cannot_be_approved_after(): void
    {
        [$owner, $agencyId] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        $this->ask($owner, $coin->id)->assertStatus(201);
        $id = (int) AgencyTopupRequest::value('id');
        $service = app(AgencyTopupService::class);

        try {
            $service->decide($id, false, 77, '  ');
            $this->fail('a reason is required');
        } catch (AgencyRequestRefused $e) {
            $this->assertSame('reason_required', $e->reason);
        }
        $row = $service->decide($id, false, 77, 'no money arrived');
        $this->assertSame(AgencyTopupRequest::REJECTED, $row->status);
        $this->assertSame('no money arrived', $row->reject_reason);

        $this->expectException(AgencyRequestRefused::class);
        try {
            $service->decide($id, true, 77);
        } finally {
            $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
            $this->assertSame(0, DB::table('charges')->where('user_type', 'agency')->where('user_id', $agencyId)->count());
        }
    }

    public function test_an_approval_past_the_balance_ceiling_writes_nothing_and_the_request_stays_pending(): void
    {
        $ceiling = ShippingAgencyCoinsEngine::OWNER_TOP_UP_MAX_COINS;
        [$owner, $agencyId] = $this->agencyOwner($ceiling - 10);
        [, $coin] = $this->transferMethod('5', 11);
        $this->ask($owner, $coin->id)->assertStatus(201);
        $id = (int) AgencyTopupRequest::value('id');

        try {
            app(AgencyTopupService::class)->decide($id, true, 77);
            $this->fail('past the ceiling');
        } catch (AgencyRequestRefused $e) {
            $this->assertSame('balance_full', $e->reason);
        }

        $this->assertSame(AgencyTopupRequest::PENDING, AgencyTopupRequest::findOrFail($id)->status);
        $this->assertSame($ceiling - 10, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame(0, DB::table('charges')->where('user_type', 'agency')->where('user_id', $agencyId)->count());
    }

    public function test_a_frozen_agency_is_not_credited_on_approval(): void
    {
        [$owner, $agencyId] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        $this->ask($owner, $coin->id)->assertStatus(201);
        DB::table('agencies')->where('id', $agencyId)->update(['is_frozen' => 1]);

        $this->expectException(AgencyRequestRefused::class);
        try {
            app(AgencyTopupService::class)->decide((int) AgencyTopupRequest::value('id'), true, 77);
        } finally {
            $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        }
    }

    public function test_buying_a_package_of_a_charging_agency_through_a_gateway_is_refused(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        $before = DB::table('coin_logs')->count();

        $this->actingToken($owner)->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);

        $this->assertSame($before, DB::table('coin_logs')->count(), 'no order is left behind');
    }
}
