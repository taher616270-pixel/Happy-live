<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The "Agency wallet" column of /admin/agencies printed `$this->current_salary`, a property nothing sets since 5125512 removed the
 * `selectRaw(... as salary)` that computed it, so every agency showed 0. The figure the column means is the agency's own wallet, spendable:
 * Agency::salary = AgencyWalletHelper::available = balance - cut_amount - pending_amount (the same number the agency sees), shown with two
 * decimals. truncateAndTrim() (floor(x*100)/100 on a float) turned 0.29 into 0.28, 8.20 into 8.19 and 19.99 into 19.98 (#537).
 * One case per value, so each passes or fails on its own.
 */
class AgencyGridWalletColumnTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    /** @return array<string, array{string, string, string, string}> balance, cut_amount, pending_amount, the cell */
    public static function wallets(): array
    {
        return [
            '18.25 = 30.50 - cut 10 - held 2.25' => ['30.50', '10.00', '2.25', '18.25'],
            '15.00 = 20 - held 5 (the held part is not spendable)' => ['20.00', '0', '5.00', '15.00'],
            '0.00 an empty wallet' => ['0', '0', '0', '0.00'],
            '0.29 (a float floor gives 0.28)' => ['0.29', '0', '0', '0.29'],
            '8.20 (a float floor gives 8.19)' => ['8.20', '0', '0', '8.20'],
            '19.99 (a float floor gives 19.98)' => ['19.99', '0', '0', '19.99'],
        ];
    }

    private function agency(string $name, string $balance, string $cut, string $pending): void
    {
        $owner = $this->fillRow('users', ['name' => $name . '-owner']);
        Schema::disableForeignKeyConstraints();
        $agency = $this->fillRow('agencies', ['name' => $name, 'type' => 1, 'app_owner_id' => $owner, 'agency_manger_id' => $owner, 'country_id' => 0]);
        Schema::enableForeignKeyConstraints();
        $this->fillRow('agency_wallets', ['agency_id' => $agency, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending]);
    }

    /** the number printed in the wallet cell of the row of $name */
    private function walletCell(string $html, string $name): ?string
    {
        $this->assertStringContainsString($name, $html, "{$name} must be on the page for this to mean anything");
        $row = substr($html, strpos($html, $name), 7000);

        return preg_match('~<span>([\d.,]+)</span>\s*<img src="[^"]*dollar\.jpg~', $row, $m) === 1 ? $m[1] : null;
    }

    #[DataProvider('wallets')]
    public function test_the_wallet_column_shows_what_the_agency_can_spend(string $balance, string $cut, string $pending, string $expected): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa513w-admin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA513W', 'type' => 'employee', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($admin), 'admin');

        $this->agency('QA513W-case', $balance, $cut, $pending);

        $html = $this->get('/admin/agencies?per_page=100')->assertOk()->getContent();

        $this->assertSame($expected, $this->walletCell($html, 'QA513W-case'));
    }
}
