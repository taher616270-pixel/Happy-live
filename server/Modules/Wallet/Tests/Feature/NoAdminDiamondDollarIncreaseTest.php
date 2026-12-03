<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Modules\Wallet\Support\AdminDiamondDollarGuard;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision 11-13: an admin adds COINS only. No panel screen or action raises a diamond (the user's, the host's monthly and total) or a
 * dollar figure of a user; a deduction is allowed only where the balance has a ledger line (exchange_diamonds).
 *
 * Three parts: the one door that lowers these balances by hand (the profile's Deduct balance: it takes a positive amount off the live row inside the UPDATE, so no
 * request can raise a balance or restore a stale one), the second layer (a user saved by a panel account never rises in these columns), and a scan of the panel code
 * (Admin / Http/Controllers / Actions / Screens, comments removed) that fails on a NEW door: a form field, a correction list or a write of one of the columns. The scan's
 * baseline is what is left to remove; it only goes down.
 */
class NoAdminDiamondDollarIncreaseTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /**
     * file => doors today. B1 (EarningsAction's give-back) and B3 (the refusal of a withdrawal) are the owner's allowed exceptions: they undo a
     * movement the ledger already holds and write the wallet tables, not these columns, so they are not in the list.
     * The files below are the other screens' own doors, to be removed by their owners (agencies: report_user and the shared users forms): the list may only shrink.
     */
    private const BASELINE = [
        // the profile's Deduct balance (the Balance Correction page is gone): two writes, `SET exchange_diamonds = exchange_diamonds - ?` and `SET points = points - ?`, each with its test (`AND <column> >= ?`) in the same statement, pinned below
        'Modules/Wallet/Admin/Controllers/DeductBalanceController.php' => 2,
        // agencies (report_user: the same correction screen with the old counters and dollar figures): to be removed by their owner. The user forms' user_diamond field is gone (1.7.53), so their two files left the list
        // report_user's 16 doors: 14 + 2 for `points` (its list entry and its correction field) since it joined NO_INCREASE_COLUMNS (wallet 1.22.47): no new door, the same
        // box, and every one of the 16 is behind refuseIncreases since agencies 1.7.50 (ReportUserRefusesDiamondAndDollarIncreasesTest)
        'Modules/AgencyApp/Http/Controllers/Admin/ReportUserController.php' => 16,
    ];

    private function panelAccount(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-noinc-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-NoInc', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    private function user(int $diamonds = 1000): User
    {
        return User::create(['name' => 'noinc-' . uniqid(), 'uid' => 'NI' . random_int(1000000, 9999999), 'email' => uniqid('noinc') . '@example.test', 'coin_balance' => 500, 'exchange_diamonds' => $diamonds]);
    }

    public function test_a_form_cannot_raise_a_column_that_was_null(): void
    {
        $user = $this->user();
        $this->actingAs($this->panelAccount(), 'admin');
        DB::table('users')->where('id', $user->id)->update(['points' => null]);

        try {
            $this->formSave($user->id, ['points' => '99999']);
            $this->fail('a NULL points row was raised');
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            $this->assertSame(422, $e->getResponse()->getStatusCode());
        }
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('points'));
    }

    public function test_the_wallet_names_no_flowers_anywhere(): void
    {
        $root = dirname(__DIR__, 2);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $hits = [];
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $rel = substr($path, strlen(str_replace('\\', '/', $root)) + 1);
            // the old migrations already ran and stay as they were; the history files and this test name the word to forbid it
            if (str_starts_with($rel, 'Database/Migrations/') || in_array($rel, ['CHANGELOG.md', 'signature.json', 'Database/migrations.inventory.json', 'Tests/Feature/NoAdminDiamondDollarIncreaseTest.php'], true) || ! is_file($path)) {
                continue;
            }
            if (stripos((string) file_get_contents($path), 'flower') !== false) {
                $hits[] = $rel;
            }
        }
        $this->assertSame([], $hits, 'flowers are gone from the wallet');
    }

    public function test_refuse_increases_judges_only_the_listed_columns_and_only_a_positive_delta(): void
    {
        $this->assertNull(AdminBalanceAdjustment::refuseIncreases(['exchange_diamonds' => -5, 'old_usd' => 0, 'coin_balance' => 99, 'gold' => 7, 'diamond_balance' => null, 'target_usd' => '']));
        $this->assertSame(422, AdminBalanceAdjustment::refuseIncreases(['old_usd' => 0.01])->getStatusCode());
        $this->assertSame(422, AdminBalanceAdjustment::refuseIncreases(['user_diamonds' => '3'])->getStatusCode());
    }

    // ---- the door that lowers

    public function test_the_deduct_door_never_raises_a_balance_and_takes_off_the_live_row_not_a_stale_figure(): void
    {
        $user = $this->user();
        DB::table('users')->where('id', $user->id)->update(['points' => 100]);
        $admin = $this->panelAccount();
        $this->actingAs($admin, 'admin');
        $post = fn (array $input) => (new \Modules\Wallet\Admin\Controllers\DeductBalanceController())(
            \Illuminate\Http\Request::create('/admin/users/' . $user->id . '/deduct-balance', 'POST', $input + ['key' => (string) \Illuminate\Support\Str::uuid(), 'reason' => 'QA correction, the reason is long enough'], [], [], ['HTTP_ACCEPT' => 'application/json']),
            $user->id
        );

        foreach (['diamonds', 'points'] as $unit) {
            foreach (['-5', '+5', '0', '1.5', '1e3'] as $bad) {
                $this->assertSame(422, $post(['unit' => $unit, 'amount' => $bad])->getStatusCode(), "$unit $bad");
            }
        }
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame([1000, 100], [(int) $row->exchange_diamonds, (int) $row->points], 'nothing rose, nothing moved');

        // the dialog was opened when the user held 1000 diamonds; a redemption took 400 since: the deduction of 300 leaves 300, not 700
        DB::table('users')->where('id', $user->id)->update(['exchange_diamonds' => 600]);
        $this->assertSame(200, $post(['unit' => 'diamonds', 'amount' => '300'])->getStatusCode());
        $this->assertSame(300, (int) DB::table('users')->where('id', $user->id)->value('exchange_diamonds'));
    }

    public function test_every_write_of_a_balance_column_in_the_deduct_door_is_a_subtraction_tested_in_the_same_statement(): void
    {
        $code = $this->code((string) file_get_contents(dirname(__DIR__, 2) . '/Admin/Controllers/DeductBalanceController.php'));
        $this->assertSame(2, preg_match_all('/SET\s+(exchange_diamonds|points)\s*=/i', $code, $sets), 'the door writes the two balances it owns');
        foreach (['exchange_diamonds', 'points'] as $column) {
            $this->assertSame(1, preg_match('/SET\s+' . $column . '\s*=\s*' . $column . '\s*-\s*\?[^;]*WHERE[^;]*AND\s+' . $column . '\s*>=\s*\?/i', $code), "{$column} is only ever lowered, and never below zero, inside the UPDATE");
        }
    }

    // ---- the second layer

    /** an Encore form over users that posts $data to a user, the way a panel form does (its saving hook is the one Form::init added) */
    private function formSave(int $id, array $data): void
    {
        $form = new \Encore\Admin\Form(new User());
        foreach (array_keys($data) as $column) {
            $form->text($column);
        }
        $form->update($id, $data);
    }

    public function test_a_panel_form_never_raises_a_diamond_or_dollar_column_and_the_admin_gets_the_422(): void
    {
        $user = $this->user();
        $this->actingAs($this->panelAccount(), 'admin');

        // a column of a feature this server does not run (total_diamond_received comes from Levels) is not part of the proof
        $columns = array_values(array_filter(['exchange_diamonds', 'diamond_balance', 'old_usd', 'target_usd', 'total_diamond_received'], static fn (string $c): bool => \Illuminate\Support\Facades\Schema::hasColumn('users', $c)));
        $this->assertNotEmpty($columns);

        foreach ($columns as $column) {
            try {
                $this->formSave($user->id, [$column => '99999']);
                $this->fail("a panel form raised $column");
            } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
                $response = $e->getResponse();
                $this->assertSame(422, $response->getStatusCode(), $column);
                $body = json_decode($response->getContent(), true);
                $this->assertSame('admin_increase_forbidden', $body['code'], $column);
                $this->assertSame(__('wallet::wallet.admin_cannot_increase'), $body['message'], $column);
                $this->assertArrayHasKey($column . '_adjustment', $body['errors'], $column);
                // the app's handler renders it as that 422, not as an error page
                $rendered = app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render(request(), $e);
                $this->assertSame(422, $rendered->getStatusCode(), $column);
            }
            $this->assertNotSame('99999', (string) DB::table('users')->where('id', $user->id)->value($column), $column . ' was written');
        }

        // a deduction and an unrelated field through the same form pass
        $this->formSave($user->id, ['exchange_diamonds' => '400', 'name' => 'renamed']);
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame(400, (int) $row->exchange_diamonds);
        $this->assertSame('renamed', $row->name);
    }

    public function test_the_systems_own_save_inside_a_panel_request_is_not_judged(): void
    {
        $user = $this->user();
        $this->actingAs($this->panelAccount(), 'admin');

        // what HostEarningsService::calculateTarget does while the panel's ChangeAgencyAction runs: a raise written by the system, a panel account logged in
        $fresh = User::find($user->id);
        $fresh->target_usd = 12.5;
        $fresh->exchange_diamonds = 5000;
        $fresh->save();
        $this->assertEqualsWithDelta(12.5, (float) DB::table('users')->where('id', $user->id)->value('target_usd'), 0.001);
        $this->assertSame(5000, (int) DB::table('users')->where('id', $user->id)->value('exchange_diamonds'));
    }

    public function test_the_mark_of_a_form_is_gone_after_its_own_save_so_a_later_system_save_of_the_same_model_passes(): void
    {
        $user = $this->user();
        $this->actingAs($this->panelAccount(), 'admin');

        $form = new \Encore\Admin\Form(new User());
        $form->text('name');
        $form->saved(function () use ($form) {
            // a saved hook that does bookkeeping on the same model (the system's write)
            $form->model()->target_usd = 7;
            $form->model()->save();
        });
        $form->update($user->id, ['name' => 'after-hook']);

        $this->assertEqualsWithDelta(7.0, (float) DB::table('users')->where('id', $user->id)->value('target_usd'), 0.001);
        $this->assertNull(request()->attributes->get(AdminDiamondDollarGuard::MARK));
    }

    public function test_a_save_of_another_user_inside_the_forms_saving_hook_does_not_clear_the_mark_of_the_forms_own_user(): void
    {
        $x = $this->user();
        $y = $this->user();
        $this->actingAs($this->panelAccount(), 'admin');

        $form = new \Encore\Admin\Form(new User());
        $form->text('exchange_diamonds');
        $form->saving(function () use ($y) {
            $other = User::find($y->id);
            $other->name = 'bumped-by-the-system';
            $other->save();
        });

        try {
            $form->update($x->id, ['exchange_diamonds' => '99999']);
            $this->fail('the raise of X passed after Y was saved');
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            $this->assertSame(422, $e->getResponse()->getStatusCode());
        }
        $this->assertSame(1000, (int) DB::table('users')->where('id', $x->id)->value('exchange_diamonds'));
        $this->assertSame('bumped-by-the-system', DB::table('users')->where('id', $y->id)->value('name'), 'the other user was saved');
    }

    public function test_only_the_very_object_the_form_saves_is_judged_not_another_instance_of_the_same_row(): void
    {
        $x = $this->user();
        $this->actingAs($this->panelAccount(), 'admin');

        $form = new \Encore\Admin\Form(new User());
        $form->text('name');
        $form->saving(function () use ($x) {
            // the system loads the same row again (a second object with the same attributes) and writes its bookkeeping
            $copy = User::find($x->id);
            $copy->target_usd = 9;
            $copy->save();
        });
        $form->update($x->id, ['name' => 'same-row-other-object']);

        $this->assertEqualsWithDelta(9.0, (float) DB::table('users')->where('id', $x->id)->value('target_usd'), 0.001);
    }

    public function test_a_value_that_is_not_a_number_is_refused_as_a_raise(): void
    {
        foreach ([true, false, [3], '5abc', 'abc', new \stdClass()] as $junk) {
            $this->assertSame(422, AdminBalanceAdjustment::refuseIncreases(['old_usd' => $junk])?->getStatusCode(), var_export($junk, true));
        }
        // nothing typed, a deduction and a zero are not raises
        $this->assertNull(AdminBalanceAdjustment::refuseIncreases(['old_usd' => null, 'target_usd' => '  ', 'exchange_diamonds' => '-5', 'diamond_balance' => 0, 'user_diamonds' => -1.5]));
        $this->assertSame(422, AdminBalanceAdjustment::refuseIncreases(['old_usd' => '5'])->getStatusCode());
    }

    /** @return array<string, string> relative path => code (comments removed) of the panel files that name one of the columns */
    private function panelFiles(): array
    {
        $root = dirname(__DIR__, 4);
        // `points` / `total_points` are left out of the scan: the word is a level threshold or a rank figure in many unrelated panel files; their doors are the screen (tested above) and AdminDiamondDollarGuard
        $columns = array_values(array_diff(AdminBalanceAdjustment::NO_INCREASE_COLUMNS, ['points', 'total_points']));
        $any = '/\b(?:' . implode('|', array_map('preg_quote', $columns)) . ')\b/';
        $found = [];
        $dirs = array_merge(
            glob($root . '/Modules/*/Admin', GLOB_ONLYDIR) ?: [],
            glob($root . '/Modules/*/Http/Controllers', GLOB_ONLYDIR) ?: [],
            glob($root . '/Modules/*/Actions', GLOB_ONLYDIR) ?: [],
            glob($root . '/Modules/*/Screens', GLOB_ONLYDIR) ?: [],
            is_dir($root . '/app/Admin') ? [$root . '/app/Admin'] : [],
        );
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/')) {
                    continue;
                }
                $code = $this->code((string) file_get_contents($path));
                if (preg_match($any, $code) === 1) {
                    $found[ltrim(substr($path, strlen(str_replace('\\', '/', $root))), '/')] = $code;
                }
            }
        }
        ksort($found);

        return $found;
    }

    private function code(string $text): string
    {
        $out = '';
        foreach (token_get_all($text) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));

                    continue;
                }
                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    /** the doors in a file's code: a form field, a correction list, a write */
    private function doors(string $code): int
    {
        $col = '(?:' . implode('|', array_map('preg_quote', array_merge(AdminBalanceAdjustment::NO_INCREASE_COLUMNS, ['user_diamond']))) . ')';
        $count = 0;
        // a form field that takes a number (display() draws no input and its column is ignored)
        $count += preg_match_all('/\$form->(?:number|decimal|text|hidden|currency|rate|slider|password)\(\s*[\'"]' . $col . '[\'"]/', $code);
        // the correction field of a balance
        $count += preg_match_all('/balanceField\(\s*\$form\s*,\s*[\'"]' . $col . '[\'"]/', $code);
        // a list of the columns a screen may correct
        if (preg_match_all('/ADJUSTABLE\w*\s*=\s*\[(.*?)\]\s*;/s', $code, $lists) > 0) {
            foreach ($lists[1] as $list) {
                $count += preg_match_all('/[\'"]' . $col . '[\'"]/', $list);
            }
        }
        // a write: increment / decrement, an assignment to the property, an SQL SET
        $count += preg_match_all('/(?:increment|decrement)\(\s*[\'"]' . $col . '[\'"]/', $code);
        $count += preg_match_all('/->' . $col . '\s*(?:[-+*.]?=)(?!=)/', $code);
        $count += preg_match_all('/\bSET\s+`?' . $col . '`?\s*=/i', $code);

        return $count;
    }

    public function test_no_panel_code_has_a_door_that_raises_a_diamond_or_a_dollar_figure_outside_the_baseline(): void
    {
        $found = [];
        foreach ($this->panelFiles() as $path => $code) {
            $n = $this->doors($code);
            if ($n > 0) {
                $found[$path] = $n;
            }
        }
        if (getenv('NO_INCREASE_DUMP') !== false) {
            fwrite(STDERR, var_export($found, true) . "\n");
        }

        foreach ($found as $path => $n) {
            $this->assertArrayHasKey($path, self::BASELINE, "$path has $n door(s) that raise a diamond or dollar column: an admin adds coins only");
            $this->assertLessThanOrEqual(self::BASELINE[$path] ?? 0, $n, "$path has more doors than the baseline: an admin adds coins only");
        }
        foreach (self::BASELINE as $path => $n) {
            $this->assertSame($n, $found[$path] ?? 0, "$path is below its baseline: lower the baseline to " . ($found[$path] ?? 0));
        }
    }

    public function test_the_scan_sees_a_door_in_a_made_up_screen(): void
    {
        $this->assertSame(1, $this->doors('<?php $form->number(\'total_diamond_received\', "x");'));
        $this->assertSame(1, $this->doors('<?php $this->balanceField($form, \'old_usd\', "x");'));
        $this->assertSame(1, $this->doors('<?php $user->increment(\'monthly_diamond_send\', 5);'));
        $this->assertSame(1, $this->doors('<?php DB::update("UPDATE users SET `target_usd` = `target_usd` + 1");'));
        $this->assertSame(1, $this->doors('<?php $form->text(\'user_diamond\', "x");'));
        $this->assertSame(0, $this->doors('<?php $form->display(\'diamond_balance\', "x"); $form->ignore([\'diamond_balance\']);'));
    }
}
