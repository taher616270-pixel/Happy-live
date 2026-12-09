<?php

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Actions\ShippingAgencyChargeAction;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Http\Resources\ChargeResourceforAgencyCharge;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Entities\ChargeInvoice;
use Modules\Wallet\Enum\UserTypeEnum;
use Modules\Wallet\Http\Resources\RecevingReportResource;

/**
 * Owner 11-15 (fady's UsersChargeAction, payment_gateways 1.10.112): a charge asks for no reason. The owner's top-up of a charge agency
 * (ShippingAgencyChargeAction) asked for a `reason` of 10 characters on every press, a top-up too. It keeps one optional "Admin note" now,
 * read by panel users only; a deduction (a correction of a wrong top-up) still says why in it, 10 characters at least.
 */
class ShippingAgencyChargeAdminNoteTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        app('cache')->put('host_agency', 1);

        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-agency-note-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA agency note', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($admin), 'admin');
        Auth::shouldUse('admin');
    }

    private function agency(int $coins = 500): int
    {
        $owner = $this->makeUser(['coin_balance' => 0]);

        return $this->insertAgency(['type' => 2, 'status' => 1, 'Shipping_agency' => 1, 'app_owner_id' => $owner->id, 'coins' => $coins, 'country_id' => $this->sharedCountryId()]);
    }

    /** @return array<string, list<string>> the validation errors of the press, [] when it went through */
    private function press(int $agencyId, array $body): array
    {
        try {
            (new ShippingAgencyChargeAction())->setAgencyId($agencyId)->handle(Request::create('/', 'POST', $body));
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }

    private function coins(int $agencyId): int
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('coins');
    }

    /** @return \Illuminate\Support\Collection<int, ChargeInvoice> */
    private function invoices(int $agencyId)
    {
        return ChargeInvoice::query()->where('user_id', $agencyId)->where('type', UserTypeEnum::AGENCY)->orderBy('id')->get();
    }

    /** RED on 1.7.70: a top-up with no reason was refused (`reason` required on every press) */
    public function test_a_top_up_asks_no_reason_and_keeps_no_note(): void
    {
        $agencyId = $this->agency();

        $this->assertSame([], $this->press($agencyId, ['amount' => '300', 'charge_type' => 'increment']));
        // the old field is not read: a top-up that sends `reason` keeps no note
        $this->assertSame([], $this->press($agencyId, ['amount' => '50', 'charge_type' => 'increment', 'reason' => 'an old reason field']));

        $this->assertSame(850, $this->coins($agencyId));
        $invoices = $this->invoices($agencyId);
        $this->assertCount(2, $invoices);
        $this->assertSame([null, null], $invoices->pluck('admin_note')->all(), 'the invoice rows');
        $this->assertSame([null, null], DB::table('charges')->whereIn('id', $invoices->pluck('charge_id'))->orderBy('id')->pluck('admin_note')->all(), 'the ledger rows');
    }

    public function test_a_top_up_keeps_its_note_trimmed_and_cut_at_255(): void
    {
        $agencyId = $this->agency();

        $this->press($agencyId, ['amount' => '10', 'charge_type' => 'increment', 'admin_note' => '  paid by bank transfer, ticket 4471  ']);
        $this->press($agencyId, ['amount' => '10', 'charge_type' => 'increment', 'admin_note' => str_repeat('ن', 400)]);
        $this->press($agencyId, ['amount' => '10', 'charge_type' => 'increment', 'admin_note' => ['x']]);

        $notes = DB::table('charges')->whereIn('id', $this->invoices($agencyId)->pluck('charge_id'))->orderBy('id')->pluck('admin_note')->all();
        $this->assertSame('paid by bank transfer, ticket 4471', $notes[0]);
        $this->assertSame(str_repeat('ن', 255), $notes[1]);
        $this->assertNull($notes[2], 'a note that is not text is no note');
        $this->assertSame(530, $this->coins($agencyId));
    }

    /** a deduction still says why: 10 characters at least, in the note; refused before a coin moves or a row is written */
    public function test_a_deduction_needs_a_reason_of_ten_characters_in_the_note(): void
    {
        $agencyId = $this->agency();

        foreach ([[], ['admin_note' => ''], ['admin_note' => 'short'], ['admin_note' => '   nine c   '], ['admin_note' => ['a wrong top-up taken back']], ['reason' => 'a wrong top-up taken back']] as $extra) {
            $errors = $this->press($agencyId, ['amount' => '200', 'charge_type' => 'decrement'] + $extra);
            $this->assertSame(['admin_note' => [__('A reason is required for a coin correction.')]], $errors, json_encode($extra));
        }
        $this->assertSame(500, $this->coins($agencyId), 'a deduction with no reason moved nothing');
        $this->assertCount(0, $this->invoices($agencyId));

        $this->assertSame([], $this->press($agencyId, ['amount' => '200', 'charge_type' => 'decrement', 'admin_note' => 'a wrong top-up taken back']));
        $this->assertSame(300, $this->coins($agencyId));
        $this->assertSame(['a wrong top-up taken back'], $this->invoices($agencyId)->pluck('admin_note')->all());
    }

    public function test_the_note_is_in_no_answer_the_app_gets(): void
    {
        $agencyId = $this->agency();
        $this->press($agencyId, ['amount' => '77', 'charge_type' => 'increment', 'admin_note' => 'only for the panel']);

        $invoice = $this->invoices($agencyId)->sole();
        $charge = Charge::query()->findOrFail($invoice->charge_id);
        $this->assertSame('only for the panel', $charge->admin_note, 'the control: the note is on the row');
        $this->assertArrayNotHasKey('admin_note', $charge->toArray());
        $this->assertStringNotContainsString('only for the panel', $charge->toJson());
        $this->assertArrayNotHasKey('admin_note', $invoice->toArray());

        // the answers of the app built on a charge row: the receiving report and the agency charge list
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse(config('auth.defaults.guard'));
        $this->actingAs($this->makeUser());
        foreach ([RecevingReportResource::class, ChargeResourceforAgencyCharge::class] as $resource) {
            $out = json_encode((new $resource($charge))->toArray(Request::create('/')));
            $this->assertStringNotContainsString('only for the panel', $out, $resource);
            $this->assertStringNotContainsString('admin_note', $out, $resource);
        }
    }

    public function test_the_form_draws_one_admin_note_and_no_reason(): void
    {
        $action = (string) file_get_contents(base_path('Modules/AgencyApp/Actions/ShippingAgencyChargeAction.php'));

        $this->assertStringContainsString("\$this->text('admin_note', __('agencyapp::admin.admin_note'))", $action);
        $this->assertDoesNotMatchRegularExpression("/text\\('reason'|->reason\\b|input\\('reason'\\)/", $action);

        // the feature's own words (it does not need payment_gateways' translations), read from the files
        $en = require base_path('Modules/AgencyApp/Resources/lang/en/admin.php');
        $ar = require base_path('Modules/AgencyApp/Resources/lang/ar/admin.php');
        $this->assertSame('Admin note', $en['admin_note']);
        $this->assertSame('ملاحظة الإدارة', $ar['admin_note']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar['admin_note_help']);
        $this->assertNotSame($en['admin_note_help'], $ar['admin_note_help']);
    }
}
