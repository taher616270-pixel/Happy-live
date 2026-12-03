<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;

/**
 * Owner 11-15, appgo-test: an admin charge of a big number of coins ("all nines") was refused with "Invalid request data.", and
 * he had not typed a billion. A number is a number: the digits an Arabic keyboard types and the thousands separators an input
 * method puts in (999,999,999) are the same whole number, anything up to 1,000,000,000 goes through, and every refusal says WHY
 * (digits only, the limit with its number, the reason a big charge needs).
 */
class AdminChargeAmountInputTest extends AgencyRegressionTestCase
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
            'email' => 'qa_input_' . uniqid(), 'password' => bcrypt('qa'), 'name' => 'QA', 'type' => 'employee',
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
    private function charge(Admin $admin, User $u, mixed $amount, array $extra = []): array
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);

        $action = (new UsersChargeAction())->setUserId($u->id);
        $payload = array_merge([
            'userId' => $u->id, 'charge_type' => 'increment', 'amount' => $amount,
            'reason_en' => 'the owner asked for it', 'reason_ar' => 'the owner asked for it',
        ], $extra);
        $toast = $action->handle(new Request($payload))->send()->getData(true)['toastr'] ?? [];

        return [$toast['type'] ?? null, (string) ($toast['content'] ?? '')];
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function numbersUpToABillion(): array
    {
        return [
            'nine nines' => ['999999999', 999999999],
            'arabic-indic digits' => ["\u{0669}\u{0669}\u{0669}\u{0669}\u{0669}\u{0669}\u{0669}\u{0669}\u{0669}", 999999999],
            'persian digits' => ["\u{06F9}\u{06F9}\u{06F9}\u{06F9}\u{06F9}\u{06F9}\u{06F9}\u{06F9}\u{06F9}", 999999999],
            'thousands commas' => ['999,999,999', 999999999],
            'arabic commas' => ["\u{0669}\u{0669}\u{0669}\u{060C}\u{0669}\u{0669}\u{0669}\u{060C}\u{0669}\u{0669}\u{0669}", 999999999],
            'spaces between groups' => ['999 999 999', 999999999],
            'a short first group' => ['1,000', 1000],
            'a short first group of two' => ['12,345', 12345],
            'exactly a billion' => ['1000000000', 1000000000],
            'six nines (owner, appgo-test)' => ['999999', 999999],
            'six nines with a comma' => ['999,999', 999999],
            'a small one' => ['111', 111],
        ];
    }

    /** @dataProvider numbersUpToABillion */
    public function test_every_way_of_typing_a_whole_number_up_to_a_billion_goes_through(string $typed, int $coins): void
    {
        $user = $this->user();

        [$type, $message] = $this->charge($this->panelAdmin(), $user, $typed);

        $this->assertSame('success', $type, "[$typed] must be charged: $message");
        $this->assertSame($coins, (int) $user->fresh()->coin_balance);
        $this->assertSame($coins, (int) $user->fresh()->total_charge_coins);
        $this->assertSame($coins, (int) DB::table('user_coin_logs')->where('user_id', $user->id)->sum('amount'));
        $this->assertEqualsWithDelta((float) $coins, (float) DB::table('charges')->where('user_id', $user->id)->sum('amount'), 0.001);
    }

    public function test_past_nine_e15_the_message_says_the_limit_and_nothing_moves(): void
    {
        $user = $this->user();

        foreach (['9000000000000001', '10000000000000000', '99999999999999999999', '9,000,000,000,000,001'] as $typed) {
            [$type, $message] = $this->charge($this->panelAdmin(), $user, $typed);
            $this->assertSame('error', $type, "[$typed]");
            $this->assertSame(__('paymentgateways::admin.charge_amount_over', ['max' => '9,000,000,000,000,000']), $message, "[$typed]");
            $this->assertStringContainsString('9,000,000,000,000,000', $message);
        }
        $this->assertSame(0, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, DB::table('charges')->where('user_id', $user->id)->count());
    }

    public function test_the_refusals_are_translated_in_both_languages_and_the_limit_is_in_the_text(): void
    {
        foreach (['en', 'ar'] as $lang) {
            $texts = require base_path("Modules/PaymentGateways/Resources/lang/{$lang}/admin.php");
            $this->assertStringContainsString(':max', $texts['charge_amount_over'], $lang);
            $this->assertNotSame('', trim($texts['charge_amount_invalid']), $lang);
        }
    }

    public function test_what_is_not_a_whole_number_says_digits_only(): void
    {
        $user = $this->user();

        foreach (['1.5', '1e3', 'abc', '', '0', '-5', '0x10', '12a',
            // a separator is a thousands grouping only between groups of exactly three digits: these are not numbers, and none is read as 15 or 1234
            '1,5', '12,34', '1,2345', '999,99', '1,0000', ',999', '999,', '1,,000', '1, 000', '1,00', "\u{0661}\u{060C}\u{0665}", '12 34', '1 5',
            // no padding either
            ' 999 999 999 ', ' 5 ', "5\n", "999\u{00A0}999\u{00A0}999"] as $typed) {
            [$type, $message] = $this->charge($this->panelAdmin(), $user, $typed);
            $this->assertSame('error', $type, "[$typed]");
            $this->assertSame(__('paymentgateways::admin.charge_amount_invalid'), $message, "[$typed]");
        }
        $this->assertSame(0, (int) $user->fresh()->coin_balance);
    }

    public function test_the_charge_form_does_not_answer_a_typed_number_with_the_librarys_own_integer_rule(): void
    {
        $source = file_get_contents(base_path('Modules/PaymentGateways/Admin/Actions/UsersChargeAction.php'));

        $this->assertStringNotContainsString("->rules('integer", $source, 'the library validates before handle() and would refuse 999,999,999 with its own line');
    }
}
