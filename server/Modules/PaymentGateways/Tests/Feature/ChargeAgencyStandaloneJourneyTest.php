<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Support\Identity\UserNumber;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Modules\PaymentGateways\Support\AgencyCoinsAudit;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A server with the wallet and the payment gateways only (run it with the modules file that switches everything else off): the admin
 * makes a charge agency from the panel (owner by the small ID), grants the trusted mark, charges it with a coin count, and the agency
 * charges a user by the small ID from the app. Each money guard is read back from the rows, and the engine is called directly where the
 * route would hide it behind the module signature.
 */
final class ChargeAgencyStandaloneJourneyTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // the stop switch is fail-closed: a server whose seeder never planted it refuses every charge
        DB::table('settings')->where('key', 'stop_charge')->delete();
        DB::table('settings')->insert(['key' => 'stop_charge', 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-ca-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA ca', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = Admin::find($id);
        $this->actingAs($this->admin, 'admin');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function person(string $tag, int $coins = 0): User
    {
        return User::forceCreate([
            'name' => 'QA ' . $tag, 'uid' => (string) random_int(940000000, 949999999),
            'email' => 'qa-ca-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'coin_balance' => $coins,
        ]);
    }

    private function makeAgency(User $owner, array $extra = []): ShippingAgency
    {
        return ShippingAgency::forceCreate(array_merge(['name' => 'QA agency', 'app_owner_id' => $owner->id, 'status' => 1, 'coins' => 0], Schema::hasColumn('agencies', 'type') ? ['type' => 2] : [], $extra));
    }

    private function adminCharge(ShippingAgency $agency, string $type, mixed $amount): void
    {
        $request = Request::create('/', 'POST', ['agency_id' => $agency->id, 'charge_type' => $type, 'amount' => $amount, 'admin_note' => 'QA probe: a reason long enough for the rule']);
        try {
            (new ChargeAction2())->handle($request);
        } catch (\RuntimeException) {
            // the engine refuses with words for the operator: nothing moved
        }
    }

    /** the form asks for the country where the countries feature is on; null (dropped by array_filter) where it is not */
    private function aCountry(): ?int
    {
        if (! \App\Support\FeatureModels::has('country')) {
            return null;
        }
        $row = [];
        foreach (['name' => 'QA-C-' . uniqid(), 'e_name' => 'QA-C', 'status' => 1, 'phone_code' => '000', 'language' => 'en', 'iso' => 'Q-' . uniqid(), 'iso3' => 'Q3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA'] as $col => $val) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return (int) DB::table('countries')->insertGetId($row);
    }

    public function test_the_admin_creates_a_charge_agency_by_the_owner_uid_and_it_keeps_the_small_id(): void
    {
        $owner = $this->person('owner');

        $this->get('/admin/charge-agency')->assertOk();
        $this->get('/admin/charge-agency/create')->assertOk();
        $this->post('/admin/charge-agency', array_filter(['name' => 'QA made', 'app_owner_id' => $owner->id, 'app_owner_id_uid' => $owner->uid, 'country_id' => $this->aCountry()]));

        $agency = ShippingAgency::where('app_owner_id', $owner->id)->first();
        $this->assertNotNull($agency, 'the agency exists, on the owner users.id and not on the uid');
        $this->assertNotSame((int) $owner->uid, (int) $agency->app_owner_id);
        $this->assertSame(2, (int) $agency->type);
        $this->assertSame(0, (int) $agency->coins);
        $this->assertSame(1, (int) $agency->status, 'a new agency starts on');
        $this->assertFalse(DB::table('charge_agencies')->where('agency_id', $agency->id)->exists(), 'a new agency is not marked verified');
    }

    public function test_the_owner_must_be_a_real_uid_and_have_no_other_charge_agency(): void
    {
        $owner = $this->person('owner');
        $this->makeAgency($owner);

        $this->post('/admin/charge-agency', array_filter(['name' => 'QA twin', 'app_owner_id' => $owner->id, 'app_owner_id_uid' => $owner->uid, 'country_id' => $this->aCountry()]));
        $this->assertSame(1, ShippingAgency::where('app_owner_id', $owner->id)->count(), 'one agency per owner');

        $this->post('/admin/charge-agency', array_filter(['name' => 'QA ghost', 'app_owner_id' => 999999999, 'app_owner_id_uid' => '2000000000', 'country_id' => $this->aCountry()]));
        $this->assertSame(0, ShippingAgency::where('name', 'QA ghost')->count(), 'an unknown uid makes nothing');

        $this->post('/admin/charge-agency', array_filter(['name' => 'QA by id', 'app_owner_id' => $this->person('other')->id, 'app_owner_id_uid' => (string) $this->person('other')->id, 'country_id' => $this->aCountry()]));
        $this->assertSame(0, ShippingAgency::where('name', 'QA by id')->count(), 'a small id typed as a uid makes nothing');
    }
    public function test_the_admin_charges_the_agency_with_a_coin_count_and_the_guards_hold(): void
    {
        $agency = $this->makeAgency($this->person('owner'));

        $this->adminCharge($agency, 'increment', '500');
        $this->assertSame(500, (int) $agency->fresh()->coins);

        $this->adminCharge($agency, 'decrement', '200');
        $this->assertSame(300, (int) $agency->fresh()->coins);

        foreach ([['decrement', '1000'], ['increment', '-5'], ['increment', '1.5'], ['increment', '0'], ['sideways', '5'], ['increment', '1e3'], ['increment', (string) (\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::ABSOLUTE_MAX_COINS + 1)]] as [$type, $amount]) {
            $this->adminCharge($agency, $type, $amount);
            $this->assertSame(300, (int) $agency->fresh()->coins, "{$type} {$amount} moves nothing");
        }
    }

    public function test_the_admin_cannot_charge_a_frozen_agency_in_either_direction(): void
    {
        $agency = $this->makeAgency($this->person('owner'), ['coins' => 300, 'is_frozen' => 1]);

        $this->adminCharge($agency, 'increment', '50');
        $this->assertSame(300, (int) $agency->fresh()->coins, 'a frozen agency gets no coins from the panel');
        $this->adminCharge($agency, 'decrement', '50');
        $this->assertSame(300, (int) $agency->fresh()->coins, 'a frozen agency loses no coins from the panel');

        $agency->forceFill(['is_frozen' => 0])->save();
        $this->adminCharge($agency, 'increment', '50');
        $this->assertSame(350, (int) $agency->fresh()->coins, 'the same press works once it is not frozen');
    }

    /** The app's home screen (charge_target_picker): it searches by the typed number (here the plain ID), then sends users.id and the count as TEXT, as a form of strings. */
    public function test_the_app_screen_finds_a_user_then_charges_him_with_the_text_it_sends(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['coins' => 300]);
        $target = $this->person('target');
        Sanctum::actingAs($owner);

        $search = $this->postJson('/api/search-user-agency', ['type' => 'user', 'id' => UserNumber::of($target)]);
        $this->assertSame(200, $search->status(), $search->getContent());
        $row = collect($search->json('data.user'))->firstWhere('id', $target->id);
        $this->assertNotNull($row, 'the search by the typed number (the public number when that add-on is on, else users.id) finds him, with users.id under id');

        $sent = $this->postJson('/api/agencies/charge-agency', ['id' => (string) $row['id'], 'amount' => '25', 'type' => 'user'], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
        $this->assertSame(200, $sent->status(), $sent->getContent());
        $this->assertSame(275, (int) $agency->fresh()->coins);
        $this->assertSame(25, (int) $target->fresh()->coin_balance);
    }

    /** The charge agency screen of the app: the agent types the number the card shows (the public number when that add-on is on, else the ID) and finds the person with users.id under id. */
    public function test_the_search_finds_a_user_by_the_number_the_app_shows(): void
    {
        $owner = $this->person('owner');
        $this->makeAgency($owner, ['coins' => 300]);
        $target = $this->person('target');
        Sanctum::actingAs($owner);

        $shown = UserNumber::of($target);
        $search = $this->postJson('/api/search-user-agency', ['type' => 'user', 'id' => $shown]);
        $this->assertSame(200, $search->status(), $search->getContent());
        $row = collect($search->json('data.user'))->firstWhere('id', $target->id);
        $this->assertNotNull($row, "the number shown on his card ($shown) finds him, and users.id is what comes back under id");
    }

    /** The panel modal "add coins" of an agency: no reason fields and no receipt are asked, and a big count goes through. */
    public function test_the_panel_add_coins_needs_neither_a_reason_nor_a_receipt(): void
    {
        $agency = $this->makeAgency($this->person('owner'), ['coins' => 0]);
        $request = Request::create('/', 'POST', ['agency_id' => $agency->id, 'charge_type' => 'increment', 'amount' => '5000000']);

        (new ChargeAction2())->handle($request);

        $this->assertSame(5000000, (int) $agency->fresh()->coins, 'a big count with no reason and no receipt is added');
        $this->assertSame(0, DB::table('charge_invoices')->where('user_id', $agency->id)->where('type', 'agency')->count(), 'no receipt, no receipt row');
    }

    /** The audit is the engine's: the charges row carries the balance after, the address and browser of the press and the admin's name. */
    public function test_a_panel_charge_keeps_its_own_audit_on_the_row(): void
    {
        $agency = $this->makeAgency($this->person('owner'), ['coins' => 700]);
        $request = Request::create('/', 'POST', ['agency_id' => $agency->id, 'charge_type' => 'increment', 'amount' => '300'], [], [], ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_USER_AGENT' => 'QA-agent/1.0']);

        (new ChargeAction2())->handle($request);

        $row = DB::table('charges')->where('agency_id', $agency->id)->latest('id')->first();
        $this->assertNotNull($row, 'the charge has its row');
        $this->assertSame(700.0, (float) $row->balance_before);
        $this->assertSame(1000.0, (float) $row->balance_after, 'the balance after the move');
        $this->assertSame('10.1.2.3', $row->actor_ip);
        $this->assertSame('QA-agent/1.0', $row->actor_agent);
        $this->assertNotSame('', trim((string) $row->actor_name), 'the name of the admin who pressed it');
    }

    /** The ceiling of one move is the engine's: another caller with a bigger count is refused and nothing moves. */
    public function test_the_engine_refuses_a_move_above_the_ceiling_whoever_calls(): void
    {
        $agency = $this->makeAgency($this->person('owner'), ['coins' => 500]);
        $engine = app(ShippingAgencyCoinsEngine::class);

        foreach ([9_000_000_000_000_001, -9_000_000_000_000_001] as $coins) {
            $accepted = false;
            try {
                $engine->panelChargeAgency($agency, $coins, '0', 1, fn () => null);
                $accepted = true;
            } catch (\RuntimeException) {
                // refused with words for the operator
            }
            $this->assertFalse($accepted, "a move of $coins coins was accepted");
        }
        $this->assertSame(500, (int) $agency->fresh()->coins, 'nothing moved');

        $engine->panelChargeAgency($agency, 9_000_000_000_000_000, '0', 1, fn () => null);
        $this->assertSame(9_000_000_000_000_500, (int) $agency->fresh()->coins, 'the ceiling itself is allowed');
    }

    /** Who is told: every deduction and every addition above 10,000, by anybody who is not the super admin. */
    public function test_the_super_admin_is_told_of_a_big_add_or_any_deduction_by_somebody_else(): void
    {
        $this->assertFalse(AgencyCoinsAudit::shouldAlert(10_000, false), 'the threshold itself is quiet');
        $this->assertTrue(AgencyCoinsAudit::shouldAlert(10_001, false));
        $this->assertTrue(AgencyCoinsAudit::shouldAlert(-1, false), 'every deduction');
        $this->assertFalse(AgencyCoinsAudit::shouldAlert(5_000_000, true), 'the super admin pressing it is not told of himself');
        $this->assertFalse(AgencyCoinsAudit::shouldAlert(50, false));

        // the notification the feature declares (slots.notification_types), planted the way the installer plants it
        $manifest = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true);
        \App\Services\Notifications\NotificationTemplates::plant(\App\Services\Notifications\NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'payment_gateways')[0], 'payment_gateways');

        $before = DB::table('admin_notifications')->count();
        AgencyCoinsAudit::alert('QA agency', 'QA staff', -250);
        $row = DB::table('admin_notifications')->latest('id')->first();
        $this->assertSame($before + 1, DB::table('admin_notifications')->count(), 'one notification for the panel');
        $this->assertStringContainsString('QA staff', (string) $row->message);
        $this->assertStringContainsString('QA agency', (string) $row->message);
        $this->assertStringContainsString('250', (string) $row->message);
    }

    public function test_the_agency_charges_a_user_by_the_small_id_with_a_coin_count(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['coins' => 300]);
        $target = $this->person('target');
        Sanctum::actingAs($owner);

        $first = $this->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $target->id, 'amount' => 120], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
        $this->assertSame(200, $first->status(), $first->getContent());
        $this->assertSame(180, (int) $agency->fresh()->coins);
        $this->assertSame(120, (int) $target->fresh()->coin_balance);

        $this->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $target->id, 'amount' => 1000], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
        $this->assertSame(180, (int) $agency->fresh()->coins, 'more than the balance moves nothing');
        $this->assertSame(120, (int) $target->fresh()->coin_balance);

        foreach (['-5', '1.5', '0', 'abc', '9000000000000001'] as $amount) {
            $this->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $target->id, 'amount' => $amount], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
            $this->assertSame(180, (int) $agency->fresh()->coins, "{$amount} moves nothing");
        }
    }

    public function test_the_engine_refuses_a_debit_past_the_balance_in_words_not_with_a_database_error(): void
    {
        $agency = $this->makeAgency($this->person('owner'), ['coins' => 300]);

        try {
            app(ShippingAgencyCoinsEngine::class)->panelChargeAgency($agency, -1000, '0', 1, fn () => null);
            $this->fail('a debit past the balance was accepted');
        } catch (QueryException $e) {
            $this->fail('the refusal came from the database (unsigned column), not from the guard: ' . $e->getMessage());
        } catch (\RuntimeException $e) {
            $this->assertSame(__('Insufficient agency balance'), $e->getMessage());
        }
        $this->assertSame(300, (int) $agency->fresh()->coins);
    }

    public function test_the_agency_to_agency_transfer_ceiling_holds_for_a_sender_who_can_afford_it(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['coins' => 5000000000]);
        $receiverAgency = $this->makeAgency($this->person('receiver owner'), ['coins' => 0]);
        Sanctum::actingAs($owner);

        $this->postJson('/api/agencies/charge-agency', ['type' => 'agency', 'id' => $receiverAgency->id, 'amount' => 9000000000000001], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
        $this->assertSame([5000000000, 0], [(int) $agency->fresh()->coins, (int) $receiverAgency->fresh()->coins], 'one coin over the ceiling moves nothing');
    }

    public function test_the_agency_to_agency_transfer_keeps_its_guards(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['coins' => 300]);
        $receiverAgency = $this->makeAgency($this->person('receiver owner'), ['coins' => 0]);
        Sanctum::actingAs($owner);
        $send = fn (mixed $amount) => $this->postJson('/api/agencies/charge-agency', ['type' => 'agency', 'id' => $receiverAgency->id, 'amount' => $amount], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);

        $this->assertSame(200, $send(100)->status());
        $this->assertSame([200, 100], [(int) $agency->fresh()->coins, (int) $receiverAgency->fresh()->coins]);

        $past = $send(201);
        $this->assertStringContainsString('Your agency does not have enough coins for this transfer.', (string) $past->getContent(), 'the refusal says why, in words (not a database error)');
        $send(9000000000000001);
        $this->assertSame([200, 100], [(int) $agency->fresh()->coins, (int) $receiverAgency->fresh()->coins], 'more than the balance or than the ceiling moves nothing');

        $receiverAgency->forceFill(['is_frozen' => 1])->save();
        $send(10);
        $receiverAgency->forceFill(['is_frozen' => 0, 'status' => 0])->save();
        $send(10);
        $this->assertSame([200, 100], [(int) $agency->fresh()->coins, (int) $receiverAgency->fresh()->coins], 'a frozen or switched-off receiver gets nothing');
    }

    public function test_a_frozen_or_switched_off_agency_does_not_charge(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['coins' => 300, 'is_frozen' => 1]);
        $target = $this->person('target');
        Sanctum::actingAs($owner);

        $this->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $target->id, 'amount' => 10], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
        $this->assertSame(300, (int) $agency->fresh()->coins, 'frozen');

        $agency->forceFill(['is_frozen' => 0, 'status' => 0])->save();
        $this->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $target->id, 'amount' => 10], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
        $this->assertSame(300, (int) $agency->fresh()->coins, 'switched off');
    }

    public function test_the_features_own_switch_closes_the_agent_api(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['coins' => 300]);
        $target = $this->person('target');
        Sanctum::actingAs($owner);
        DB::table('app_features')->updateOrInsert(['slug' => 'payment_gateways'], ['status' => 0, 'updated_at' => now(), 'created_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus('payment_gateways');
        try {
            $this->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $target->id, 'amount' => 10], ['Idempotency-Key' => 'qa-ca-' . uniqid()]);
            $this->assertSame(300, (int) $agency->fresh()->coins, 'closed switch moves nothing');
        } finally {
            DB::table('app_features')->where('slug', 'payment_gateways')->update(['status' => 1]);
            \App\Services\AppFeatureService::forgetStatus('payment_gateways');
        }
    }

    public function test_my_data_carries_the_door_for_the_owner_of_a_charge_agency_only(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner);
        $other = $this->person('other');

        $mine = UserPayload::extras(null, 'my_data', $owner);
        $this->assertSame($agency->id, $mine['charge_agency']['id']);
        $this->assertArrayNotHasKey('charge_agency', UserPayload::extras(null, 'my_data', $other));
    }

    public function test_the_panel_screen_reads_in_arabic_with_no_colour_of_its_own_and_no_badge(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['name' => 'Panel agency', 'coins' => 12]);
        $agency->applyChargerSwitches(1, null);
        $this->assertTrue(app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->isGranted((int) $agency->id));

        app()->setLocale('ar');
        foreach (['/admin/charge-agency', '/admin/charge-agency/create', '/admin/charge-agency/' . $agency->id . '/edit'] as $uri) {
            $response = $this->get($uri . '?locale=ar');
            $this->assertSame(200, $response->status(), $uri);
            $html = (string) $response->getContent();
            // the screen's own markup (not the panel's frame): from the page title to the end of the content
            $this->assertStringContainsString('وكالات الشحن', $html, $uri);
            $this->assertStringNotContainsString('charge_agencies', $html, "{$uri}: an untranslated key");
            $this->assertStringNotContainsString('paymentgateways::', $html, "{$uri}: an untranslated key");
            $this->assertStringNotContainsString('Verified', $html, "{$uri}: the mark reads in Arabic");
            $this->assertDoesNotMatchRegularExpression('/style="[^"]*(color|background)[^"]*#[0-9a-fA-F]{3,8}/', $html, "{$uri}: a colour of its own");
            $this->assertDoesNotMatchRegularExpression('/(badge|label-success|fa-check-circle|verified-badge)/i', $this->between($html, 'Panel agency', '</table>'), "{$uri}: no badge in the card");
        }
        $list = (string) $this->get('/admin/charge-agency?locale=ar')->getContent();
        $this->assertStringContainsString('موثّقة', $list);
        $this->assertStringContainsString('Panel agency', $list);
    }

    private function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        if ($start === false) {
            return '';
        }
        $end = strpos($html, $to, $start);

        return substr($html, $start, ($end === false ? strlen($html) : $end) - $start);
    }

    public function test_the_owner_card_carries_what_the_app_screen_reads_and_a_visitor_gets_no_contact_data(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['name' => 'Card agency', 'coins' => 777, 'phone' => '0100', 'img' => 'a.png']);
        $visitor = $this->person('visitor');

        Sanctum::actingAs($owner);
        $mine = $this->getJson('/api/agencies/get-info');
        $mine->assertOk();
        $data = (array) $mine->json('data');
        foreach (['id', 'name', 'img', 'status', 'phone', 'coins', 'payment_methods', 'owner', 'salaryTransfer'] as $key) {
            $this->assertArrayHasKey($key, $data, "the owner's card carries {$key}: the app screen reads it");
        }
        // the agency has no countries and no list of the panel's payment methods any more (owner 2026-11-16)
        $this->assertArrayNotHasKey('countries', $data);
        $this->assertArrayNotHasKey('payments', $data);
        $this->assertSame([$agency->id, 'Card agency', 777, '0100', 'a.png'], [$data['id'], $data['name'], $data['coins'], $data['phone'], $data['img']]);
        $this->assertSame($owner->id, $data['owner']['id']);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($visitor);
        $seen = (array) $this->getJson('/api/agencies/get-info/' . $agency->id)->json('data');
        $this->assertSame('Card agency', $seen['name']);
        foreach (['phone', 'coins', 'payments', 'countries', 'notice', 'url'] as $key) {
            $this->assertArrayNotHasKey($key, $seen, "a visitor does not see {$key}");
        }
    }

    public function test_the_real_my_data_answer_carries_charge_agency_for_the_owner_and_not_for_anybody_else(): void
    {
        $owner = $this->person('owner');
        $agency = $this->makeAgency($owner, ['name' => 'Door agency', 'is_frozen' => 1]);
        $other = $this->person('other');

        Sanctum::actingAs($owner);
        $mine = $this->getJson('/api/my-data');
        $mine->assertOk();
        $this->assertSame(
            ['id' => $agency->id, 'name' => 'Door agency', 'image' => '', 'is_frozen' => true],
            $mine->json('data.charge_agency'),
            'the owner gets the door in the answer the app reads'
        );

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($other);
        $theirs = $this->getJson('/api/my-data');
        $theirs->assertOk();
        $this->assertArrayNotHasKey('charge_agency', (array) $theirs->json('data'));
    }
}
