<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use App\Features\FeatureInstaller;
use Modules\PaymentGateways\Http\Resources\ChargeResourceforAgencyCharge;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Http\Resources\RecevingReportResource;
use ReflectionMethod;
use Modules\Wallet\Entities\ChargeInvoice;
use Modules\Wallet\Entities\UserCoinLog;
use Modules\Wallet\Http\Resources\UserCoinLogItemResource;
use Modules\Wallet\Http\Resources\UserCoinLogResource;

/**
 * Owner 2026-11-15: "there is no such thing as a reason for a charge: one person charges, why would he give a reason?" The admin charge
 * asks for no reason at any size (up to the billion coins), and keeps ONE optional note, "Admin note", which panel users read in the
 * charge report and the app never gets.
 */
class AdminChargeNoteTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['charges', 'charge_invoices', 'admin_users', 'user_coin_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa_note_' . uniqid(), 'password' => bcrypt('qa'), 'name' => 'QA', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::find($id);
    }

    private function user(): User
    {
        $u = User::factory()->create(['coin_balance' => 0, 'total_charge_coins' => 0, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $u->forceFill(['uid' => $u->id])->save();

        return $u;
    }

    /** @return array{0: string|null, 1: string} the toast type and its text */
    private function charge(User $u, mixed $amount, array $extra = []): array
    {
        $admin = $this->panelAdmin();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);

        $payload = array_merge(['userId' => $u->id, 'charge_type' => 'increment', 'amount' => $amount], $extra);
        $toast = (new UsersChargeAction())->setUserId($u->id)->handle(new Request($payload))->send()->getData(true)['toastr'] ?? [];

        return [$toast['type'] ?? null, (string) ($toast['content'] ?? '')];
    }

    public function test_999999_goes_through_with_no_note_at_all(): void
    {
        $user = $this->user();

        [$type, $message] = $this->charge($user, '999999');

        $this->assertSame('success', $type, $message);
        $this->assertSame(999999, (int) $user->fresh()->coin_balance);
        $this->assertNull(DB::table('charges')->where('user_id', $user->id)->value('admin_note'));
    }

    public function test_a_billion_goes_through_and_the_next_number_is_refused_with_the_limit(): void
    {
        $user = $this->user();

        [$type] = $this->charge($user, '1000000000');
        $this->assertSame('success', $type);
        $this->assertSame(1000000000, (int) $user->fresh()->coin_balance);

        [$type, $message] = $this->charge($user, '9000000000000001');
        $this->assertSame('error', $type);
        $this->assertSame(__('paymentgateways::admin.charge_amount_over', ['max' => '9,000,000,000,000,000']), $message);
        // the texts are read from the files: the translation namespace is not always loaded in a test
        $en = require base_path('Modules/PaymentGateways/Resources/lang/en/admin.php');
        $ar = require base_path('Modules/PaymentGateways/Resources/lang/ar/admin.php');
        $this->assertSame('The most you can charge is 1,000,000,000 coins.', str_replace(':max', '1,000,000,000', $en['charge_amount_over']));
        $this->assertSame('أقصى مبلغ للشحن 1,000,000,000 كوينز.', str_replace(':max', '1,000,000,000', $ar['charge_amount_over']));
        $this->assertSame(1000000000, (int) $user->fresh()->coin_balance);
    }

    public function test_the_note_is_kept_on_the_charge_and_on_its_invoice_row(): void
    {
        $user = $this->user();

        [$type, $message] = $this->charge($user, '500', ['admin_note' => '  paid by bank transfer, ticket 4471  ']);

        $this->assertSame('success', $type, $message);
        $charge = Charge::where('user_id', $user->id)->sole();
        $this->assertSame('paid by bank transfer, ticket 4471', $charge->admin_note);
        $this->assertSame('paid by bank transfer, ticket 4471', ChargeInvoice::where('charge_id', $charge->id)->value('admin_note'));
        $this->assertFalse(Schema::hasColumn('charges', 'reason_en') || Schema::hasColumn('charges', 'reason_ar') || Schema::hasColumn('charge_invoices', 'reason_en') || Schema::hasColumn('charge_invoices', 'reason_ar'));
    }

    public function test_a_note_that_is_not_text_is_ignored_and_a_long_one_is_cut(): void
    {
        $user = $this->user();

        [$type] = $this->charge($user, '10', ['admin_note' => ['x']]);
        $this->assertSame('success', $type);

        [$type] = $this->charge($user, '10', ['admin_note' => str_repeat('ن', 400)]);
        $this->assertSame('success', $type);

        $notes = DB::table('charges')->where('user_id', $user->id)->orderBy('id')->pluck('admin_note')->all();
        $this->assertNull($notes[0]);
        $this->assertSame(255, mb_strlen($notes[1]));
    }

    public function test_the_form_asks_for_one_note_and_the_reports_read_it(): void
    {
        $action = file_get_contents(base_path('Modules/PaymentGateways/Admin/Actions/UsersChargeAction.php'));
        $this->assertStringContainsString("\$this->text('admin_note', __('paymentgateways::admin.admin_note'))", $action);
        $this->assertDoesNotMatchRegularExpression('/reason_(en|ar)|reason (en|ar)/', $action);

        $this->assertSame('Admin note', (require base_path('Modules/PaymentGateways/Resources/lang/en/admin.php'))['admin_note']);
        $this->assertSame('ملاحظة الإدارة', (require base_path('Modules/PaymentGateways/Resources/lang/ar/admin.php'))['admin_note']);

        foreach (['Modules/Wallet/Admin/Concerns/ChargeReportTrait.php', 'Modules/PaymentGateways/Admin/Controllers/ChargeReportController.php'] as $report) {
            $this->assertStringContainsString('->admin_note', file_get_contents(base_path($report)), $report);
        }
    }

    public function test_the_note_is_in_no_answer_the_app_gets(): void
    {
        $user = $this->user();
        $this->charge($user, '77', ['admin_note' => 'only for the panel']);

        $charge = Charge::where('user_id', $user->id)->sole();
        $this->assertArrayNotHasKey('admin_note', $charge->toArray());
        $this->assertStringNotContainsString('only for the panel', $charge->toJson());
        $invoice = ChargeInvoice::where('charge_id', $charge->id)->sole();
        $this->assertArrayNotHasKey('admin_note', $invoice->toArray());

        // the real answers of the app: the receiving report and the agency charge list, built on a charge that carries a note
        $viewer = $this->user();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse(config('auth.defaults.guard'));
        $this->actingAs($viewer);
        foreach ([RecevingReportResource::class, ChargeResourceforAgencyCharge::class] as $resource) {
            $out = json_encode((new $resource($charge))->toArray(Request::create('/')));
            $this->assertStringNotContainsString('only for the panel', $out, $resource);
            $this->assertStringNotContainsString('admin_note', $out, $resource);
        }
    }

    public function test_a_deduction_needs_a_reason_and_a_charge_does_not(): void
    {
        $user = $this->user();
        $this->charge($user, '3000000');
        $this->assertSame(3000000, (int) $user->fresh()->coin_balance);

        foreach ([[], ['admin_note' => ''], ['admin_note' => 'short'], ['admin_note' => ['x']]] as $extra) {
            [$type, $message] = $this->charge($user, '2000000', ['charge_type' => 'decrement'] + $extra);
            $this->assertSame('error', $type, json_encode($extra));
            $this->assertSame(__('A reason is required for a coin correction.'), $message);
        }
        $this->assertSame(3000000, (int) $user->fresh()->coin_balance, 'a deduction with no reason moved nothing');
        $this->assertSame(1, Charge::where('user_id', $user->id)->count());

        [$type, $message] = $this->charge($user, '2000000', ['charge_type' => 'decrement', 'admin_note' => 'wrong top-up, ticket 4471']);
        $this->assertSame('success', $type, $message);
        $this->assertSame(1000000, (int) $user->fresh()->coin_balance);
        $this->assertSame('wrong top-up, ticket 4471', Charge::where('user_id', $user->id)->orderByDesc('id')->value('admin_note'));
    }

    public function test_the_two_migrations_are_declared_so_a_running_server_upgrades_them(): void
    {
        $installer = new FeatureInstaller(base_path('Modules'), base_path('modules_statuses.json'));
        $destructive = new ReflectionMethod($installer, 'destructive');

        foreach ([
            ['Wallet', 'wallet', '2026_11_15_100000_charges_carry_one_admin_note'],
            ['PaymentGateways', 'payment_gateways', '2026_11_15_100000_charge_invoices_carry_one_admin_note'],
        ] as [$dir, $slug, $name]) {
            $manifest = json_decode(file_get_contents(base_path("Modules/{$dir}/feature.json")), true);
            $this->assertSame([], $destructive->invoke($installer, $dir, [$name], $slug, $manifest), "{$slug}: the upgrade must not refuse {$name}");

            // the shape the guard refuses: the same migration with the declaration taken out
            $manifest['slots']['data']['legacy_migrations'] = array_values(array_filter(
                $manifest['slots']['data']['legacy_migrations'],
                fn ($n) => ! str_contains((string) $n, $name)
            ));
            $this->assertNotSame([], $destructive->invoke($installer, $dir, [$name], $slug, $manifest), "{$slug}: undeclared it is a destructive migration");
        }
    }

    public function test_the_note_on_the_coin_ledger_line_reaches_no_app_answer(): void
    {
        $user = $this->user();
        $this->charge($user, '88', ['admin_note' => 'ledger-only-note']);

        $this->assertSame('ledger-only-note', DB::table('f_wallet__coin_ledger')->where('user_id', $user->id)->value('reason'), 'the note is on the ledger line: the shape this test guards');

        $lines = UserCoinLog::where('user_id', $user->id)->get();
        $this->assertNotEmpty($lines);
        $request = Request::create('/');
        foreach ([UserCoinLogResource::class, UserCoinLogItemResource::class] as $resource) {
            $json = json_encode($resource::collection($lines)->toArray($request));
            $this->assertStringNotContainsString('ledger-only-note', $json, $resource);
        }

        $hits = [];
        foreach (['Modules/*/Http/*/*.php', 'Modules/*/Http/*/*/*.php', 'app/Http/*/*.php', 'app/Http/*/*/*.php'] as $pattern) {
            foreach (glob(base_path($pattern)) ?: [] as $file) {
                $src = file_get_contents($file);
                if (str_contains($src, 'f_wallet__coin_ledger') || str_contains($src, 'CoinLedger::TABLE')) {
                    $hits[] = $file;
                }
            }
        }
        $this->assertSame([], $hits, 'no app-facing controller or resource reads the coin ledger table (its reason column carries the admin note)');
    }
}
