<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Controllers\UserChargeHistoryController;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The charge screens (the reports, the charge-to-user list, the charge agencies list, a user's charge history, the details list and a gateway's
 * packages) draw their cells with the panel kit: no inline style, no AdminLTE label or Bootstrap badge, no hand-made flex wrapper. Every screen
 * opens, and each cell carries what it showed before (the names, the figures, the packages).
 */
class ChargeScreensAreTheKitTest extends TestCase
{
    use DatabaseTransactions;
    use FillsRows;
    use ProvisionsAdminRbac;

    private int $user;

    private int $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        app('translator')->setLoaded([]);
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa-kit-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA KIT', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        Cache::flush();
        Cache::put('host_agency', 1);
        $this->actingAs(Admin::find($id), 'admin');

        $gateway = PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'strip', 'status' => 1]);
        $this->gateway = (int) $gateway->id;
        Coin::create(['usd' => 1, 'coin' => 1234, 'status' => 1, 'payment_gateway_id' => $gateway->id]);
        $owner = $this->fillRow('users', ['name' => 'KITSCREEN-OWNER', 'uid' => (string) random_int(760000000, 769999999)]);
        $this->user = $this->fillRow('users', ['name' => 'KITSCREEN-USER', 'uid' => (string) random_int(770000000, 779999999), 'coin_balance' => 4321]);
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'KITSCREEN-AGENCY', 'type' => 2, 'status' => 1, 'app_owner_id' => $owner, 'coins' => 5000, 'created_at' => now(), 'updated_at' => now()]);
        $this->fillRow('charges', ['charger_id' => 0, 'charger_type' => 'dash', 'user_id' => $this->user, 'user_type' => 'user', 'amount' => '1000', 'usd' => '10']);
        $this->fillRow('charges', ['charger_id' => 0, 'charger_type' => 'host_agency', 'user_id' => $this->user, 'user_type' => 'user', 'amount' => '500', 'usd' => '5']);
        $this->fillRow('charges', ['charger_id' => $agency, 'charger_type' => 'agency', 'user_id' => $this->user, 'user_type' => 'user', 'amount' => '600', 'usd' => '6']);
        $this->fillRow('coin_logs', ['user_id' => $this->user, 'method' => 'strip', 'status' => 1, 'obtained_coins' => 700, 'paid_usd' => '7', 'trx' => 'KITSCREEN-TRX']);
    }

    /** what the cells of a grid are made of: everything between the table tags */
    private function table(string $uri): string
    {
        $html = (string) $this->get($uri)->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<table[^>]*grid-table.*?</table>~s', $html, $m), $uri . ': the grid is on the page');

        return $m[0];
    }

    private function assertKitOnly(string $grid, string $uri): void
    {
        $withoutImages = preg_replace('~<img[^>]*>~', '', $grid);   // the library's own image column keeps its size in a style
        $this->assertStringNotContainsString("style='", $withoutImages, $uri);
        $this->assertStringNotContainsString('label label-', $grid, $uri . ': an AdminLTE label');
        $this->assertStringNotContainsString("class='badge", $grid, $uri . ': a Bootstrap badge');
        $this->assertStringNotContainsString('display: flex', $grid, $uri . ': a hand-made flex wrapper');
    }

    public function test_the_charge_reports_open_and_draw_their_cells_with_the_kit(): void
    {
        foreach (['/admin/charges-reports', '/admin/charges-reports?name=host', '/admin/charges-reports?name=shipping-agency-activity', '/admin/charges-reports?name=stripe', '/admin/charges-reports?name=in-app-purchas'] as $uri) {
            $this->assertKitOnly($this->table($uri), $uri);
        }
    }

    public function test_the_stripe_tab_still_lists_the_payment_with_what_it_paid(): void
    {
        $grid = $this->table('/admin/charges-reports?name=stripe');

        $this->assertStringContainsString('KITSCREEN-TRX', $grid);
        $this->assertStringContainsString('pnl-ucell', $grid, 'the amounts are kit cells');
    }

    public function test_the_charge_lists_open_and_show_the_same_things_in_kit_cells(): void
    {
        $users = $this->table('/admin/user-charges');
        $this->assertKitOnly($users, '/admin/user-charges');
        $this->assertStringContainsString('KITSCREEN-USER', $users);
        $this->assertStringContainsString('4,321', $users, 'the coin balance of the user');

        $agencies = $this->table('/admin/charges');
        $this->assertKitOnly($agencies, '/admin/charges');
        $this->assertStringContainsString('KITSCREEN-AGENCY', $agencies);
        $this->assertStringContainsString('5,000', $agencies, 'the coins of the agency');

        $packages = $this->table('/admin/coins/' . $this->gateway);
        $this->assertKitOnly($packages, 'the packages');
        $this->assertStringContainsString('1234', $packages);
    }

    public function test_a_users_charge_history_opens_on_both_tabs(): void
    {
        foreach (['charge-to', 'charge-from'] as $scope) {
            $uri = '/admin/user-charge-history/' . $this->user . '?scope=' . $scope;
            $this->assertKitOnly($this->table($uri), $uri);
        }
    }

    public function test_the_back_button_of_a_users_charge_history_goes_to_the_charge_to_user_grid(): void
    {
        $html = (string) $this->get('/admin/user-charge-history/' . $this->user . '?scope=charge-to')->assertOk()->getContent();

        $this->assertStringContainsString('/admin/user-charges', $html, 'the back button leads to the screen the history is reached from');
        $this->assertStringNotContainsString('reset-balance', $html, 'the back button of this page does not lead to the reset-balance grid');
    }

    public function test_the_charge_history_cells_keep_their_figures_and_the_party_with_its_kind(): void
    {
        $this->assertStringContainsString('12.50', UserChargeHistoryController::renderUsdColumn(12.5));
        $this->assertStringContainsString('1,500', UserChargeHistoryController::renderCoinColumn(1500));

        $party = UserChargeHistoryController::renderUserInfo(['name' => 'KITSCREEN-PARTY', 'uid' => '123', 'image' => null, 'url' => '/admin/users/1'], 'agency', 'agency');
        $this->assertStringContainsString('KITSCREEN-PARTY', $party);
        $this->assertStringContainsString('UID', $party);
        $this->assertStringContainsString('pnl-badge--success', $party, 'the kind of the party (Agency / User) is a kit badge');
        $this->assertStringNotContainsString("style='", $party);

        $this->assertStringContainsString('pnl-badge', UserChargeHistoryController::renderUserInfo(['name' => '', 'uid' => ''], 'user', 'user'), 'an unknown party is a kit badge');
    }

    public function test_a_stack_of_cells_is_one_kit_stack(): void
    {
        $html = GridCells::stack(GridCells::amount(5, null), GridCells::amount(6, null));

        $this->assertStringContainsString('class="pnl-stack"', $html);
        $this->assertSame(2, substr_count($html, 'pnl-ucell'));
    }

    /** the region charge report belongs to the positions feature's page, so its grid is drawn directly instead of through a route */
    public function test_the_region_charge_report_draws_every_receiver_kind_and_the_creator_with_the_kit(): void
    {
        $manager = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-region-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'KITREGION-MANAGER', 'type' => 'sub_region', 'created_at' => now(), 'updated_at' => now()]);
        $country = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-country-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'KITREGION-COUNTRY', 'type' => 'country', 'created_at' => now(), 'updated_at' => now()]);
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'KITREGION-AGENCY', 'type' => 2, 'status' => 1, 'app_owner_id' => $this->user, 'coins' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['agency', $agency], ['sub_region', $manager], ['country', $country]] as [$type, $receiver]) {
            $this->fillRow('charges', ['charger_id' => $manager, 'charger_type' => 'region', 'user_id' => $receiver, 'user_type' => $type, 'amount' => '777', 'usd' => '7', 'amount_type' => 1]);
        }
        $this->fillRow('charges', ['charger_id' => $manager, 'charger_type' => 'region', 'user_id' => 999999, 'user_type' => 'sub_region', 'amount' => '778', 'usd' => '8', 'amount_type' => 1]);

        $controller = app(\Modules\PaymentGateways\Admin\Controllers\AdminRegionChargeController::class);
        $grid = (new \ReflectionMethod($controller, 'grid'))->invoke($controller);
        $html = (string) $grid->render();
        $table = preg_replace('~<img[^>]*>~', '', $html);

        $this->assertStringContainsString('KITREGION-AGENCY', $html, 'the receiving agency');
        $this->assertStringContainsString('KITREGION-MANAGER', $html, 'the sub area manager and the creator');
        $this->assertStringContainsString('777', $html);
        $this->assertStringContainsString('pnl-ucell', $html);
        $this->assertStringContainsString('pnl-badge', $html, 'the kind of the receiver is a kit badge');
        $this->assertStringNotContainsString("style='", preg_replace('~<(form|div)[^>]*filter[^>]*>.*?</\1>~s', '', $table) ?? $table, 'no inline style in the cells');
        $this->assertStringNotContainsString("class='badge", $html);
        $this->assertStringNotContainsString('display: flex', $html);
        $this->assertStringNotContainsString("class='text-danger'", $html, 'a row without a receiver is a kit badge');
    }

    public function test_the_charge_row_buttons_carry_the_row_id_and_print_no_script(): void
    {
        // the user charge also draws a fresh charge key each time its modal opens (one press, one key)
        $script = (new \Modules\PaymentGateways\Admin\Actions\UsersChargeAction())->actionScript();
        $this->assertStringStartsWith("$('#vid').val(data.pickId);", $script, 'the library runs this on the click: the id of the row goes to the modal');
        $this->assertStringContainsString("$('#charge_key_field').val(", $script);
        $this->assertSame("$('#vid').val(data.pickId);", (new \Modules\PaymentGateways\Admin\Actions\ChargeAction2())->actionScript());

        $picker = GridCells::picker(42, 'Charge', 'charge_action');
        $this->assertStringContainsString('data-pick-id="42"', $picker);
        $this->assertStringContainsString('charge_action', $picker);
        $this->assertStringContainsString('pnl-btn--primary', $picker);
        $this->assertStringNotContainsString('onclick', $picker);
        $this->assertStringNotContainsString('<script', $picker);
        $this->assertStringNotContainsString('javascript:', $picker);

        $report = GridCells::reportLink('/admin/user-charges-report/42', 'Reports');
        $this->assertStringContainsString('href="/admin/user-charges-report/42"', $report);
        $this->assertStringNotContainsString('onclick', $report);
    }

    public function test_the_charge_status_words_follow_the_admin_language(): void
    {
        $this->fillRow('charges', ['charger_id' => 0, 'charger_type' => 'dash', 'user_id' => $this->user, 'user_type' => 'user', 'amount' => '321', 'usd' => '3']);
        $this->fillRow('charges', ['charger_id' => 0, 'charger_type' => 'dash', 'user_id' => $this->user, 'user_type' => 'user', 'amount' => '-50', 'usd' => '1']);
        app()->setLocale('ar');
        app('translator')->setLoaded([]);

        $grid = $this->table('/admin/charges-reports?locale=ar');

        $this->assertStringNotContainsString('>Increment<', $grid);
        $this->assertStringNotContainsString('>Decrement<', $grid);
        $this->assertStringContainsString(__('Increment'), $grid);
        $this->assertStringContainsString(__('Decrement'), $grid);
        $this->assertNotSame('Increment', __('Increment'), 'the word has an Arabic translation');
    }

    public function test_the_english_names_in_a_right_to_left_sentence_are_isolated_and_the_sentences_get_their_own_lines(): void
    {
        $text = 'Copy this into your Stripe Dashboard: Developers, then Webhooks. Save <b>x</b> in the Webhook Secret box.';

        app()->setLocale('en');
        $this->assertSame(e('Copy this into your Stripe Dashboard: Developers, then Webhooks.') . '<br>' . e('Save <b>x</b> in the Webhook Secret box.'), (string) \Modules\PaymentGateways\Support\IsolatedText::of($text), 'a left-to-right language gets the plain escaped text');

        app()->setLocale('ar');
        $html = (string) \Modules\PaymentGateways\Support\IsolatedText::of('انسخ الرابط في لوحة Stripe Dashboard ثم Developers. احفظ <b>x</b> في Webhook Secret');
        $this->assertStringContainsString('<bdi dir="ltr">Stripe Dashboard</bdi>', $html);
        $this->assertStringContainsString('<bdi dir="ltr">Developers</bdi>', $html);
        $this->assertStringContainsString('<bdi dir="ltr">Webhook Secret</bdi>', $html);
        $this->assertSame(1, substr_count($html, '<br>'), 'two sentences, two lines');
        $this->assertStringNotContainsString('<b>', $html, 'the text stays escaped');
        app()->setLocale('en');
    }

    public function test_the_two_notices_of_a_gateway_card_are_full_width_in_the_same_grid(): void
    {
        $html = (string) $this->get('/admin/payment-coins/' . $this->gateway . '/edit?locale=ar')->assertOk()->getContent();

        $this->assertSame(2, preg_match_all('~class="[^"]*pnl-alert[^"]*\bspan-2\b[^"]*"~', $html), 'the Stripe keys notice and the "gateway opens when" notice both span the grid');
        $this->assertSame(1, preg_match('~<bdi dir="ltr">Webhook</bdi>|<bdi dir="ltr">Stripe Dashboard</bdi>~', $html), 'the English names of the webhook hint are isolated');
    }
}
