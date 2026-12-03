<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use App\Admin\Support\UserGridColumns;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Providers\PaymentGatewaysServiceProvider;
use Tests\Feature\Regression\RegressionTestCase;

/** W5-71: the charge button of the user list is the payment feature's column (key 'charge'), same permissions and look as before */
final class ChargeUserGridColumnTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UserGridColumns::flush();
        PaymentGatewaysServiceProvider::registerUserGridColumns();
    }

    protected function tearDown(): void
    {
        UserGridColumns::flush();
        parent::tearDown();
    }

    private function grid(): object
    {
        return new class {
            public array $columns = [];

            public function column(string $key, string $label): object
            {
                $col = new class($key, $label) {
                    public ?\Closure $display = null;
                    public ?string $style = null;

                    public function __construct(public string $key, public string $label)
                    {
                    }

                    public function display(\Closure $c): static
                    {
                        $this->display = $c;

                        return $this;
                    }

                    public function style(string $s): static
                    {
                        $this->style = $s;

                        return $this;
                    }
                };
                $this->columns[] = $col;

                return $col;
            }
        };
    }

    private function admin(array $can): object
    {
        return new class($can) {
            public function __construct(private array $can)
            {
            }

            public function can(string $p): bool
            {
                return in_array($p, $this->can, true);
            }
        };
    }

    private function drawn(array $can, string $screen = 'users'): array
    {
        $grid = $this->grid();
        UserGridColumns::apply($grid, $screen, $this->admin($can));

        return $grid->columns;
    }

    public function test_the_payment_feature_owns_the_charge_column_and_the_base_no_longer_draws_it(): void
    {
        $this->assertNotContains('charge', UserGridColumns::BASE_KEYS, 'the base still draws it too: the button would appear twice');
        $this->assertSame('payment', UserGridColumns::registered()['charge'] ?? null);
    }

    public function test_the_column_shows_for_either_permission_or_star_and_for_nobody_else(): void
    {
        foreach ([['add-switch-charge-to-user'], ['*']] as $can) {
            $this->assertCount(1, $this->drawn($can), implode(',', $can));
        }
        // the history permission belongs to the "Charge reports" line of the three-dots menu (owner 2026-11-16), no longer to the charge column
        $this->assertSame([], $this->drawn(['history-switch-charge-to-user']));
        $this->assertSame([], $this->drawn(['something-else']));
        $this->assertSame([], $this->drawn(['*'], 'free-users'), 'only the users list had this column');
    }

    public function test_the_column_keeps_its_label_key_style_and_draws_the_charge_action(): void
    {
        $col = $this->drawn(['*'])[0];
        $user = $this->makeUser();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'w571_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'w571', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $this->assertSame(__('Charge'), $col->label);
        $this->assertSame('white-space: nowrap;', $col->style);
        $html = (string) $col->display->call($user);
        $this->assertStringContainsString('data-pick-id="' . $user->id . '"', $html, 'the button of THIS row');
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('<script', $html, 'the page script is printed once through Admin::script, not in a row');
        $this->assertStringContainsString('charge_action', $html);
        $this->assertStringContainsString('modules-paymentgateways-admin-actions-userschargeaction', $html);
    }

    public function test_the_label_follows_the_admin_language_at_render_time(): void
    {
        app()->setLocale('ar');
        $ar = $this->drawn(['*'])[0]->label;
        app()->setLocale('en');
        $en = $this->drawn(['*'])[0]->label;

        $this->assertSame(__('Charge', [], 'ar'), $ar);
        $this->assertSame(__('Charge', [], 'en'), $en);
        $this->assertNotSame($ar, $en);
    }
}
