<?php

namespace Modules\AgencyApp\Tests\Feature\I18n;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Actions\ShippingAgencyChargeAction;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Owner 11-13, the translation system: one field per text, not one per language. The owner's coin correction of a shipping agency
 * takes one note (owner 11-15: the optional `admin_note`, a reason only for a deduction); the agency page names a country in the reader's language through the country's own translations
 * (Country::transName()), not the Arabic column for Arabic and `e_name` for every other language.
 */
class AgencyTextsInOneLanguageTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        app('cache')->put('host_agency', 1);

        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-one-lang-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA one language', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($admin), 'admin');
        Auth::shouldUse('admin');
    }

    /** the reason check of the owner's deduction: the validation errors it raises for this body, [] when it lets the body through */
    private function reasonErrors(int $agencyId, array $body): array
    {
        try {
            (new ShippingAgencyChargeAction())->setAgencyId($agencyId)->handle(Request::create('/', 'POST', $body + ['amount' => '100', 'charge_type' => 'decrement']));
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }

    /** RED on 7c470d2e77: the action read reason_en / reason_ar only, so the one reason the form sends was "no reason" and the correction was refused */
    public function test_the_shipping_agency_correction_takes_one_note(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $agencyId = $this->insertAgency(['type' => 2, 'status' => 1, 'Shipping_agency' => 1, 'app_owner_id' => $owner->id, 'coins' => 500, 'country_id' => $this->sharedCountryId()]);

        $this->assertSame([], $this->reasonErrors($agencyId, ['admin_note' => 'a wrong top-up taken back']), 'the one note box was not read');
        // the control: a deduction with no reason is still refused, on the one field the form draws
        $this->assertSame(['admin_note'], array_keys($this->reasonErrors($agencyId, [])));
        // and the old names (per language, and the `reason` of 1.7.69) are not read any more
        $this->assertSame(['admin_note'], array_keys($this->reasonErrors($agencyId, ['reason_en' => 'a wrong top-up taken back', 'reason_ar' => 'a wrong top-up taken back'])));
        $this->assertSame(['admin_note'], array_keys($this->reasonErrors($agencyId, ['reason' => 'a wrong top-up taken back'])));
    }

    /**
     * The owner's correction moves the agency's coins by the amount, up for a top-up and down for a deduction, and keeps the one reason typed on
     * the ledger row and on its invoice, for each (Mariam's review: a lost or replaced reason and a flipped sign of the deduction lived).
     */
    public function test_a_top_up_then_a_deduction_move_the_coins_and_keep_each_reason_on_its_ledger_row_and_invoice(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $agencyId = $this->insertAgency(['type' => 2, 'status' => 1, 'Shipping_agency' => 1, 'app_owner_id' => $owner->id, 'coins' => 500, 'country_id' => $this->sharedCountryId()]);
        $up = 'QA top-up of the shipping agency ' . uniqid();
        $down = 'QA deduction of the shipping agency ' . uniqid();
        $press = fn (array $body) => (new ShippingAgencyChargeAction())->setAgencyId($agencyId)->handle(Request::create('/', 'POST', $body));
        $press(['amount' => '300', 'charge_type' => 'increment', 'admin_note' => $up]);
        $this->assertSame(800, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'the top-up');

        $press(['amount' => '200', 'charge_type' => 'decrement', 'admin_note' => $down]);
        $this->assertSame(600, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'the deduction');

        $invoices = \Modules\Wallet\Entities\ChargeInvoice::query()->where('user_id', $agencyId)->where('type', \Modules\Wallet\Enum\UserTypeEnum::AGENCY)->orderBy('id')->get();
        $this->assertCount(2, $invoices);
        $this->assertSame([[$up], [$down]], $invoices->map(fn ($i) => [$i->admin_note])->all(), 'the reason on each invoice');

        $rows = DB::table('charges')->whereIn('id', $invoices->pluck('charge_id'))->orderBy('id')->get(['admin_note']);
        $this->assertSame([[$up], [$down]], $rows->map(fn ($r) => [$r->admin_note])->all(), 'the reason on each ledger row');
    }

    /** RED on 7c470d2e77: the join requests named the country by its e_name column for every language but Arabic, not by the country's own translation */
    public function test_the_agency_page_names_a_country_in_the_readers_language(): void
    {
        $country = (int) DB::table('countries')->insertGetId([
            'name' => 'QA-AR-' . uniqid(), 'e_name' => 'QA-COLUMN-' . uniqid(), 'status' => '1',
            'translations' => json_encode(['en' => 'QA-EN-NAME', 'es' => 'QA-ES-NOMBRE']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = $this->makeUser(['country_id' => $country]);
        $agencyId = $this->insertAgency(['type' => 1, 'status' => 1, 'app_owner_id' => $owner->id, 'country_id' => $country]);
        $applicant = $this->makeUser(['country_id' => $country, 'name' => 'QA-APPLICANT']);
        DB::table('agency_join_requests')->insert(['user_id' => $applicant->id, 'agency_id' => $agencyId, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $html = (string) $this->get("/admin/agencies/profile/{$agencyId}?tab=requests")->assertOk()->getContent();

        $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, 'the page drew an exception');
        $this->assertStringContainsString('QA-APPLICANT', $html, 'the control: the join request is on the page');
        $this->assertStringContainsString('QA-EN-NAME', $html, 'the country is not named by its translation in the panel language (en)');
        $this->assertStringNotContainsString('QA-COLUMN-', $html);
    }
}
