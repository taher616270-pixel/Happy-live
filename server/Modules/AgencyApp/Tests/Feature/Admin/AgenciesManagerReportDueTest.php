<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#513: the "Due" column of the agencies-manager report fetched /admin/due-salary, a route removed with the
 * agency-manager position (5125512), so every manager showed $0 whatever his agencies hold. The old formula was
 * (sum of the agencies' salary rows x agency_manager_percentage) - pulled out; the percentage row exists on no client and the
 * pull-out table is gone, because the wallet is now the one pot: what a manager is due is what his host agencies can spend, the same
 * number the agency sees (Agency::salary = AgencyWalletHelper::available = balance - cut_amount - pending_amount).
 *
 * The cell is drawn on the server (no route, no fetch), so the page itself carries the figure.
 */
class AgenciesManagerReportDueTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    private function manager(string $name): array
    {
        $app = $this->fillRow('users', ['name' => $name . '-app']);
        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa513-' . uniqid(), 'password' => bcrypt('x'), 'name' => $name, 'type' => 'employee', 'app_id' => $app,
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$admin, $app];
    }

    private function agencyWithWallet(int $managerAppId, int $type, string $balance, string $cut = '0', string $pending = '0'): int
    {
        Schema::disableForeignKeyConstraints();
        $agency = $this->fillRow('agencies', ['type' => $type, 'agency_manger_id' => $managerAppId, 'app_owner_id' => $managerAppId, 'country_id' => 0]);
        Schema::enableForeignKeyConstraints();
        $this->fillRow('agency_wallets', ['agency_id' => $agency, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending]);

        return $agency;
    }

    /** the figure of the Due cell of the row of $name */
    private function dueOf(string $html, string $name): ?string
    {
        $this->assertStringContainsString($name, $html, "{$name} must be on the report for this to mean anything");
        $row = substr($html, strpos($html, $name), 6000);

        return preg_match('~data-due="(-?[\d.]+)"~', $row, $m) === 1 ? $m[1] : null;
    }

    public function test_due_is_what_the_managers_host_agencies_can_spend(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa513-admin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA513', 'type' => 'employee', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($admin), 'admin');

        [, $two] = $this->manager('QA513-host');
        $this->agencyWithWallet($two, 1, '30.50', '10.00', '2.25');   // 18.25 spendable (balance - cut - held)
        $this->agencyWithWallet($two, 2, '500.00');                   // the same owner's SHIPPING agency (type 2, coins) never counts
        [, $held] = $this->manager('QA513-held');
        $this->agencyWithWallet($held, 1, '20.00', '0', '5.00');      // 15.00: the held 5 is not spendable
        [, $other] = $this->manager('QA513-other');
        $this->agencyWithWallet($other, 1, '99.99');                  // someone else's agency never leaks into the others
        $this->manager('QA513-none');                                 // manages nothing

        $html = $this->get('/admin/reports?name=agencies_manger&per_page=100')->assertOk()->getContent();

        $this->assertSame('18.25', $this->dueOf($html, 'QA513-host'), 'balance 30.50 - cut 10 - held 2.25; the shipping agency of the same owner adds nothing');
        $this->assertSame('15.00', $this->dueOf($html, 'QA513-held'), 'the amount held for a pending withdrawal is not due now');
        $this->assertSame('99.99', $this->dueOf($html, 'QA513-other'));
        $this->assertSame('0.00', $this->dueOf($html, 'QA513-none'), 'a manager with no agency is due nothing');
        $this->assertStringContainsString('$18.25', $html, 'and the cell shows it');
        $this->assertStringNotContainsString('due-salary', $html, 'no fetch to the retired route any more');
    }
}
