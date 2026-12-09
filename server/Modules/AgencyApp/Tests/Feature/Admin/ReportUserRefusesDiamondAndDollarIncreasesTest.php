<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision 11-13: an admin adds COINS only. The user report's balance correction (PUT admin/report_user/{id}, its saved hook
 * applyBalanceAdjustments) raised diamond_balance, old_usd, target_usd, target_token_usd and total_diamond_received with a raw update the
 * wallet's form guard never sees (Adam 11-14: 5000, 77, 33 and 9 landed). Every column of AdminBalanceAdjustment::NO_INCREASE_COLUMNS is
 * refused with the wallet's 422 when it goes up, the drawn ones and the ones a hand-made POST names; a deduction still lands, and so does a raise of
 * a balance outside the list.
 */
final class ReportUserRefusesDiamondAndDollarIncreasesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** the edit form's own payload minus the inputs the update path never round-trips */
    private const CRASHERS = ['monthly_diamond_received', 'lang', 'current_app_version'];

    /** the start of every balance of the fixture: deductions have room */
    private const START = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin form guards need the MySQL schema.');
        }
        Cache::put('host_agency', 1);

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-runoinc-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-ReportUserNoIncrease', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** @return array<string, array{0: string}> every column an admin never raises (the wallet's one list) */
    public static function noIncreaseColumns(): array
    {
        $cases = [];
        foreach (AdminBalanceAdjustment::NO_INCREASE_COLUMNS as $column) {
            $cases[$column] = [$column];
        }

        return $cases;
    }

    /** @dataProvider noIncreaseColumns */
    public function test_a_raise_of_a_diamond_or_dollar_column_is_refused_and_moves_nothing(string $column): void
    {
        if (! Schema::hasColumn('users', $column)) {
            $this->markTestSkipped("users.{$column} is not on this server");
        }
        $user = $this->makeUser();
        $payload = $this->renderedEditPayload($user->id);
        $payload[$column . '_adjustment'] = '77';
        $payload['coin_balance_adjustment_reason'] = 'QA raise that must be refused';

        $response = $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT']);

        $response->assertStatus(422);
        $this->assertSame(AdminBalanceAdjustment::INCREASE_FORBIDDEN_CODE, $response->json('code'));
        $this->assertArrayHasKey($column . '_adjustment', (array) $response->json('errors'));
        $this->assertEquals(self::START, DB::table('users')->where('id', $user->id)->value($column), "{$column} went up");
    }

    /** @return array<string, array{0: string}> the whole-number no-increase columns this form draws: their rule is `integer`, which a JSON `true` passes */
    public static function wholeNoIncreaseColumns(): array
    {
        $cases = [];
        foreach (['diamond_balance', 'monthly_diamond_send', 'total_diamond_send', 'total_diamond_received'] as $column) {
            $cases[$column] = [$column];
        }

        return $cases;
    }

    /**
     * Adam 11-14: a JSON `true` passed `refuseIncreases` (is_numeric(true) is false), the `integer` rule took it, and the writer's (int) made it
     * +1 on every request. It is refused with the wallet's 422 and the column stays where it was.
     *
     * @dataProvider wholeNoIncreaseColumns
     */
    public function test_a_json_true_on_a_diamond_column_is_refused_and_moves_nothing(string $column): void
    {
        if (! Schema::hasColumn('users', $column)) {
            $this->markTestSkipped("users.{$column} is not on this server");
        }
        $user = $this->makeUser();

        $response = $this->putJsonCorrection($user->id, [$column . '_adjustment' => true]);

        $response->assertStatus(422);
        $this->assertSame(AdminBalanceAdjustment::INCREASE_FORBIDDEN_CODE, $response->json('code'));
        $this->assertArrayHasKey($column . '_adjustment', (array) $response->json('errors'));
        $this->assertEquals(self::START, DB::table('users')->where('id', $user->id)->value($column), "a JSON true raised {$column}");
    }

    /** @return array<string, array{0: string, 1: mixed}> every whole diamond column with each value that is not a number */
    public static function wholeNoIncreaseColumnsWithNonNumbers(): array
    {
        $cases = [];
        foreach (array_keys(self::wholeNoIncreaseColumns()) as $column) {
            foreach (['false' => false, 'array' => ['5'], 'text' => 'abc'] as $kind => $value) {
                $cases["{$column} {$kind}"] = [$column, $value];
            }
        }

        return $cases;
    }

    /**
     * false, an array and text that is not a number are refused as well, and the column does not move: the field's `integer` rule sees them
     * first (the form sends the admin back to the page with the box's error), and the wallet's guard refuses them too behind it.
     *
     * @dataProvider wholeNoIncreaseColumnsWithNonNumbers
     */
    public function test_a_json_value_that_is_not_a_number_on_a_diamond_column_is_refused_and_moves_nothing(string $column, mixed $value): void
    {
        if (! Schema::hasColumn('users', $column)) {
            $this->markTestSkipped("users.{$column} is not on this server");
        }
        $user = $this->makeUser();

        $response = $this->putJsonCorrection($user->id, [$column . '_adjustment' => $value]);

        $response->assertStatus(302)->assertSessionHasErrors([$column . '_adjustment']);
        $this->assertEquals(self::START, DB::table('users')->where('id', $user->id)->value($column), "a JSON " . json_encode($value) . " moved {$column}");
    }

    /** a raise posted beside a deduction is refused too, and nothing of the correction moves */
    public function test_a_raise_beside_another_correction_refuses_the_whole_correction(): void
    {
        $user = $this->makeUser();
        $payload = $this->renderedEditPayload($user->id);
        $payload['points_adjustment'] = '-25';
        $payload['diamond_balance_adjustment'] = '5000';
        $payload['coin_balance_adjustment_reason'] = 'QA raise beside a points deduction';

        $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT'])->assertStatus(422);

        $row = DB::table('users')->where('id', $user->id)->first(['points', 'diamond_balance']);
        $this->assertSame(self::START, (int) $row->points);
        $this->assertSame(self::START, (int) $row->diamond_balance);
    }

    /** @return array<string, array{0: string}> the no-increase columns this form draws and corrects: a deduction of each still lands */
    public static function drawnNoIncreaseColumns(): array
    {
        $cases = [];
        foreach (['points', 'diamond_balance', 'old_usd', 'target_usd', 'target_token_usd', 'monthly_diamond_send', 'total_diamond_send', 'total_diamond_received'] as $column) {
            $cases[$column] = [$column];
        }

        return $cases;
    }

    /** @dataProvider drawnNoIncreaseColumns */
    public function test_a_deduction_of_a_diamond_or_dollar_column_still_lands(string $column): void
    {
        if (! Schema::hasColumn('users', $column)) {
            $this->markTestSkipped("users.{$column} is not on this server");
        }
        $user = $this->makeUser();
        $payload = $this->renderedEditPayload($user->id);
        $payload[$column . '_adjustment'] = '-40';
        $payload['coin_balance_adjustment_reason'] = 'QA deduction that lands';

        $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT'])->assertSessionHasNoErrors();

        $this->assertEquals(self::START - 40, DB::table('users')->where('id', $user->id)->value($column), "the deduction of {$column} did not land");
    }

    /**
     * Owner 11-14: the admin never raises the points. A raise of them is refused with the wallet's 422 and nothing moves (the list-wide
     * case above covers points and total_points; this one names the decision on the box the form draws).
     */
    public function test_a_raise_of_the_points_is_refused_and_moves_nothing(): void
    {
        $user = $this->makeUser();
        $payload = $this->renderedEditPayload($user->id);
        $payload['points_adjustment'] = '25';
        $payload['coin_balance_adjustment_reason'] = 'QA points raise that must be refused';

        $response = $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT']);

        $response->assertStatus(422);
        $this->assertSame(AdminBalanceAdjustment::INCREASE_FORBIDDEN_CODE, $response->json('code'));
        $this->assertArrayHasKey('points_adjustment', (array) $response->json('errors'));
        $this->assertSame(self::START, (int) DB::table('users')->where('id', $user->id)->value('points'));
    }

    /** room_coins is outside the wallet's list but deduct-only on this form (ReportUserController::DEDUCT_ONLY_BALANCES, int 1.7.43): a raise is refused with its own code, nothing is written */
    public function test_a_raise_of_a_balance_outside_the_list_is_refused_by_this_forms_own_rule(): void
    {
        if (! Schema::hasColumn('users', 'room_coins')) {
            $this->markTestSkipped('users.room_coins is not on this server');
        }
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['room_coins' => self::START]);
        $payload = $this->renderedEditPayload($user->id);
        $payload['room_coins_adjustment'] = '25';
        $payload['coin_balance_adjustment_reason'] = 'QA room coins that land';

        $response = $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT']);

        $response->assertStatus(422);
        $this->assertSame(\Modules\AgencyApp\Http\Controllers\Admin\ReportUserController::INCREASE_REFUSED_CODE, $response->json('code'));
        $this->assertSame(self::START, (int) DB::table('users')->where('id', $user->id)->value('room_coins'));
    }

    /**
     * Owner 11-12: an admin charges or deducts coins, never raises the number (coins come in through the admin charge on the ledger). The coin
     * box is the wallet's DEDUCTION field: a positive number is taken; a negative (a raise typed the old way), zero or text is refused with
     * the wallet's 422 `coin_deduction_invalid` before anything is read or written. Before, a raise reached AdminBalanceAdjustment::record
     * inside the transaction and ended as a 500.
     */
    public function test_the_coin_box_only_deducts_and_a_raise_is_a_422_not_a_500(): void
    {
        foreach (['-250', '0', '-1'] as $typed) {
            $user = $this->makeUser();
            $payload = $this->renderedEditPayload($user->id);
            $payload['coin_balance_adjustment'] = $typed;
            $payload['coin_balance_adjustment_reason'] = 'QA coin raise that must be refused';

            $response = $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT']);

            $response->assertStatus(422);
            $this->assertSame(AdminBalanceAdjustment::DEDUCTION_INVALID_CODE, $response->json('code'), "typed {$typed}");
            $this->assertArrayHasKey('coin_balance_adjustment', (array) $response->json('errors'), "typed {$typed}");
            $this->assertSame(self::START, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), "typed {$typed} moved the coins");
            $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count(), "typed {$typed} wrote a coin line");
        }

        $user = $this->makeUser();
        $payload = $this->renderedEditPayload($user->id);
        $payload['coin_balance_adjustment'] = '250';
        $payload['coin_balance_adjustment_reason'] = 'QA coin deduction that lands';

        $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT'])->assertSessionHasNoErrors();

        $this->assertSame(self::START - 250, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), '250 typed is 250 taken');
    }

    /** the help of a diamond or dollar box says "deduct only", from one key in each language file (no text per language in the code) */
    public function test_the_deduct_only_help_is_one_key_in_both_language_files(): void
    {
        foreach (['ar', 'en'] as $lang) {
            $texts = json_decode((string) file_get_contents(base_path("Modules/AgencyApp/Resources/lang/{$lang}.json")), true);
            $this->assertIsString($texts['report_user_deduct_only_help'] ?? null, "the key is missing in {$lang}.json");
            $this->assertNotSame('', trim($texts['report_user_deduct_only_help']), "the key is empty in {$lang}.json");
            // its old name said "diamonds and dollars ... admins add coins": wrong since the points and the coins only go down too
            $this->assertArrayNotHasKey('report_user_diamond_dollar_deduct_only_help', $texts, "the retired key is still in {$lang}.json");
        }
    }

    /** the edit page draws that help under the diamond and dollar boxes, and the add-or-deduct help under a balance outside the list */
    public function test_the_edit_page_tells_the_admin_a_diamond_or_dollar_box_only_deducts(): void
    {
        $user = $this->makeUser();
        app()->setLocale('en');

        $html = $this->get('/admin/report_user/' . $user->id . '/edit')->assertOk()->getContent();

        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $helpOf = function (string $name) use ($xpath): string {
            $input = $xpath->query('//input[@name="' . $name . '"]')->item(0);
            $this->assertNotNull($input, "{$name} is not drawn");
            // the help the form draws for this box: the hint of the nearest wrapper of the input that holds one (the panel kit's pnl-hint, or
            // laravel-admin's help-block), wherever it sits beside the input
            $hint = './/*[contains(concat(" ", normalize-space(@class), " "), " pnl-hint ") or contains(concat(" ", normalize-space(@class), " "), " help-block ")]';
            $wrapper = $xpath->query('ancestor::*[' . $hint . '][1]', $input)->item(0);
            $this->assertNotNull($wrapper, "{$name} has no hint around it");
            $this->assertSame(1, $xpath->query('.//input[contains(@name, "_adjustment")]', $wrapper)->length, "{$name}: the wrapper found holds another box too");
            $help = $xpath->query($hint, $wrapper)->item(0);
            $this->assertNotNull($help, "{$name} has no help");

            return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $help->textContent));
        };

        $deductOnly = __('report_user_deduct_only_help');
        $this->assertNotSame('report_user_deduct_only_help', $deductOnly, 'the key is not translated');
        $this->assertSame($deductOnly, $helpOf('diamond_balance_adjustment'));
        $this->assertSame($deductOnly, $helpOf('old_usd_adjustment'));
        $this->assertSame($deductOnly, $helpOf('points_adjustment'));
        $this->assertSame(__('wallet::wallet.coin_deduction_help'), $helpOf('coin_balance_adjustment'));
        $this->assertSame($deductOnly, $helpOf('room_coins_adjustment'));
    }

    /** owner 11-14: the flowers are gone. The edit page draws no flowers box (value or correction) and the detail page shows no flowers row */
    public function test_the_user_report_draws_no_flowers_box_or_row(): void
    {
        $user = $this->makeUser();
        app()->setLocale('en');

        $edit = new \DOMXPath($this->dom($this->get('/admin/report_user/' . $user->id . '/edit')->assertOk()->getContent()));
        $this->assertGreaterThan(0, $edit->query('//input[@name="points_adjustment"]')->length, 'the edit form did not render');
        foreach (['flowers', 'flowers_value', 'flowers_adjustment', 'flowers_value_adjustment'] as $name) {
            $this->assertSame(0, $edit->query('//*[@name="' . $name . '"]')->length, "the edit form still draws {$name}");
        }

        $show = new \DOMXPath($this->dom($this->get('/admin/report_user/' . $user->id)->assertOk()->getContent()));
        $this->assertGreaterThan(0, $show->query('//*[contains(concat(" ", normalize-space(@class), " "), " pnl-dl__row ")]/dt[normalize-space()="Points"]')->length, 'the detail page did not render its rows');
        foreach (['Flowers', 'Flowers value'] as $label) {
            $this->assertSame(0, $show->query('//dt[normalize-space()="' . $label . '"] | //label[normalize-space()="' . $label . '"]')->length, "the detail page still shows {$label}");
        }
    }

    /** a hand-made PUT that names the flowers (absolute or as a correction) moves neither column: the form declares no flowers field */
    public function test_a_hand_made_put_of_the_flowers_moves_nothing(): void
    {
        if (! Schema::hasColumn('users', 'flowers') || ! Schema::hasColumn('users', 'flowers_value')) {
            $this->markTestSkipped('users.flowers is not on this server');
        }
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['flowers' => self::START, 'flowers_value' => self::START]);
        $payload = $this->renderedEditPayload($user->id);
        // on top of what the form drew (an old form drew empty flowers boxes: `+=` would keep them empty and prove nothing)
        $payload = array_merge($payload, ['flowers' => '9999', 'flowers_value' => '9999', 'flowers_adjustment' => '50', 'flowers_value_adjustment' => '5.5']);
        $payload['coin_balance_adjustment_reason'] = 'QA flowers that must not move';

        $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT'])->assertSessionHasNoErrors();

        $row = DB::table('users')->where('id', $user->id)->first(['flowers', 'flowers_value']);
        $this->assertEquals(self::START, $row->flowers, 'flowers moved');
        $this->assertEquals(self::START, $row->flowers_value, 'flowers_value moved');
    }

    private function dom(string $html): \DOMDocument
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);

        return $dom;
    }

    private function makeUser(): User
    {
        $balances = ['coin_balance' => self::START, 'points' => self::START];
        foreach (AdminBalanceAdjustment::NO_INCREASE_COLUMNS as $column) {
            if (Schema::hasColumn('users', $column)) {
                $balances[$column] = self::START;
            }
        }

        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'type_user' => 0, 'agency_id' => 0] + $balances);
    }

    /** the edit form's own payload with `$over` on top, sent as JSON (a value keeps its JSON type: true stays a boolean) */
    private function putJsonCorrection(int $userId, array $over): \Illuminate\Testing\TestResponse
    {
        $payload = array_merge($this->renderedEditPayload($userId), $over, ['coin_balance_adjustment_reason' => 'QA value that is not a number']);

        return $this->putJson('/admin/report_user/' . $userId, $payload + ['_token' => csrf_token(), '_method' => 'PUT']);
    }

    private function renderedEditPayload(int $userId): array
    {
        $response = $this->get('/admin/report_user/' . $userId . '/edit');
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $payload = [];

        foreach ($xpath->query('//form//input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if ($name === '' || in_array($name, ['_token', '_method'], true) || in_array($type, ['file', 'submit', 'button'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked')) {
                continue;
            }
            $payload[$name] = $input->getAttribute('value');
        }
        foreach ($xpath->query('//form//select') as $select) {
            if ($select->getAttribute('name') === '') {
                continue;
            }
            $value = '';
            foreach ($xpath->query('.//option', $select) as $option) {
                if ($option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                    break;
                }
            }
            $payload[$select->getAttribute('name')] = $value;
        }

        // the form declares columns of features not installed here: posted back they die on "Unknown column" before the correction
        $columns = array_flip(Schema::getColumnListing('users'));
        $payload = array_filter(
            $payload,
            fn ($name) => isset($columns[$name]) || str_ends_with($name, '_adjustment') || in_array($name, ['coin_balance_adjustment_reason', 'confirm_amount'], true),
            ARRAY_FILTER_USE_KEY
        );

        return array_diff_key($payload, array_flip(self::CRASHERS));
    }
}
