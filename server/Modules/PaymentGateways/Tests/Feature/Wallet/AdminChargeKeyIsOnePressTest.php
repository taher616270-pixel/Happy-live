<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Modules\Wallet\Entities\Charge;

/**
 * The operator's charge_key is ONE press: the same key and the same movement is a repeat (nothing moves twice, the operator is
 * told it is done), the same key for another amount or direction is an error the operator reads (never a quiet "Success" for
 * a movement that did not happen), and the form hands every opening of the modal its own key so a double click is a repeat.
 */
class AdminChargeKeyIsOnePressTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.ledger_mode' => 'strict']);
        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa_key_' . uniqid(), 'password' => bcrypt('qa'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function action(Admin $admin, User $u): UsersChargeAction
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);
        $action = new UsersChargeAction();
        $action->setUserId($u->id);

        return $action;
    }

    private function press(Admin $admin, User $u, string $type, $amount, array $extra = []): array
    {
        $r = $this->action($admin, $u)->handle(new Request(array_merge(['userId' => $u->id, 'charge_type' => $type, 'amount' => $amount, 'admin_note' => 'key test reason'], $extra)));

        return $r->send()->getData(true)['toastr'] ?? [];
    }

    private function bal(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function user(int $balance): User
    {
        return User::factory()->create(['coin_balance' => $balance, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
    }

    public function test_the_same_key_for_a_different_amount_is_an_error_and_moves_nothing(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(100);
        $this->press($admin, $u, 'increment', 50, ['charge_key' => 'ysf-key-1']);

        $toast = $this->press($admin, $u, 'increment', 9000, ['charge_key' => 'ysf-key-1']);

        $this->assertSame('error', $toast['type'] ?? null);
        $this->assertSame(150, $this->bal($u));
        $this->assertSame(1, Charge::where('user_id', $u->id)->count());
    }

    public function test_the_same_key_for_the_other_direction_is_an_error_and_moves_nothing(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(100);
        $this->press($admin, $u, 'increment', 50, ['charge_key' => 'ysf-key-2']);

        $toast = $this->press($admin, $u, 'decrement', 150, ['charge_key' => 'ysf-key-2']);

        $this->assertSame('error', $toast['type'] ?? null);
        $this->assertSame(150, $this->bal($u));
        $this->assertSame(1, Charge::where('user_id', $u->id)->count());
    }

    public function test_a_repeat_of_a_deduction_that_emptied_the_balance_is_still_a_repeat(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(100);
        $this->press($admin, $u, 'decrement', 100, ['charge_key' => 'ysf-key-3']);

        $toast = $this->press($admin, $u, 'decrement', 100, ['charge_key' => 'ysf-key-3']);

        $this->assertSame('success', $toast['type'] ?? null, 'the second press of the same open form is the same press, not an insufficient balance');
        $this->assertSame(0, $this->bal($u));
        $this->assertSame(1, Charge::where('user_id', $u->id)->count());
    }

    public function test_the_form_carries_a_charge_key_field_and_each_opening_makes_a_new_key(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(0);
        $action = $this->action($admin, $u);

        \Encore\Admin\Admin::$html = [];
        $action->render();
        $modal = implode('', \Encore\Admin\Admin::$html);
        $this->assertStringContainsString('name="charge_key"', $modal, 'a form with no charge_key sends none, so a double press charges twice');

        $script = $action->actionScript();
        $this->assertStringContainsString('#charge_key_field', $script);
        $this->assertStringContainsString('Math.random()', $script, 'the key is made on every opening, not once on page render');
    }

    public function test_two_presses_of_one_open_form_charge_once(): void
    {
        $admin = $this->panelAdmin();
        $u = $this->user(0);

        $this->press($admin, $u, 'increment', 500, ['charge_key' => 'acform1']);
        $this->press($admin, $u, 'increment', 500, ['charge_key' => 'acform1']);

        $this->assertSame(500, $this->bal($u));
        $this->assertSame(1, Charge::where('user_id', $u->id)->count());
    }
}
