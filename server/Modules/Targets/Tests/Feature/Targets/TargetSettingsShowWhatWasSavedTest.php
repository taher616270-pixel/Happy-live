<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Helpers\Common;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The target settings page saved the excess-diamonds switch, its mode, the
 * achieved-day hours and the weights to the settings table (where the excess-diamonds run, the mic-day timer and the payout read them) and
 * showed them back from settings.json, which never held them on a client server: a switch saved on came back off, a mode saved "coins" came
 * back "do nothing", and the next save of the tab sent that back. The file here carries the opposite of what is saved, so a page that reads
 * it is caught.
 */
class TargetSettingsShowWhatWasSavedTest extends TestCase
{
    use DatabaseTransactions;
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;

    private const KEYS = ['remaining_diamonds_action', 'remaining_diamonds', 'hours_days', 'hours', 'days', 'diamonds'];

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'settings'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        // what a client's settings.json says is the opposite of every value saved below
        $this->backupAppSettingsFiles((string) json_encode([
            'remaining_diamonds_action' => '0', 'remaining_diamonds' => 'nothing', 'hours_days' => '1',
            'hours' => '0', 'days' => '0', 'diamonds' => '100',
        ]));

        DB::table('settings')->whereIn('key', self::KEYS)->delete();
        Cache::flush();
        Cache::forever('host_agency', 1);

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'excess_' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'excess switch admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = Admin::findOrFail($id);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        Cache::flush();

        parent::tearDown();
    }

    private function page(): string
    {
        return (string) $this->actingAs($this->admin, 'admin')->get('/admin/agency-target-settings?firsttab=remaining_diamonds')->assertOk()->getContent();
    }

    private function save(string $uri, array $data): void
    {
        $this->actingAs($this->admin, 'admin')->post($uri, $data)->assertRedirect()->assertSessionHasNoErrors();
    }

    private function switchIsOn(string $html): bool
    {
        $this->assertSame(1, preg_match('/<input type="checkbox" id="remaining_diamonds_action"[^>]*>/', $html, $input), 'the switch is on the page');

        return (bool) preg_match('/\schecked[\s>]/', $input[0]);
    }

    public function test_the_excess_diamonds_switch_and_mode_come_back_as_saved_and_as_the_run_reads_them(): void
    {
        $this->save(route('admin.app.settings.update'), ['remaining_diamonds_action' => '1', 'remaining_diamonds' => 'coins']);

        $html = $this->page();
        $this->assertTrue($this->switchIsOn($html), 'a switch saved on shows on');
        $this->assertMatchesRegularExpression('/<option value="coins"\s+selected/', $html, 'the saved mode is the one selected');
        $this->assertDoesNotMatchRegularExpression('/<option value="nothing"\s+selected/', $html);
        $this->assertSame('1', (string) Common::getSettingValue('remaining_diamonds_action'), 'the run reads it on');
        $this->assertSame('coins', Common::getSettingValue('remaining_diamonds'));

        $this->save(route('admin.app.settings.update'), ['remaining_diamonds_action' => '0', 'remaining_diamonds' => 'diamonds']);

        $html = $this->page();
        $this->assertFalse($this->switchIsOn($html), 'a switch saved off shows off');
        $this->assertMatchesRegularExpression('/<option value="diamonds"\s+selected/', $html);
        $this->assertSame('0', (string) Common::getSettingValue('remaining_diamonds_action'));
    }

    public function test_the_achieved_day_hours_and_the_weights_come_back_as_saved(): void
    {
        $this->save(route('admin.app.settings.update'), ['hours_days' => '3']);
        $this->save(route('admin.target-percentage'), ['hours' => '20', 'days' => '30', 'diamonds' => '50']);

        $html = $this->page();
        $this->assertStringContainsString('id="hours_days" name="hours_days" value="3"', $html);
        $this->assertStringContainsString('id="percentage_hours" name="hours" value="20"', $html);
        $this->assertStringContainsString('id="percentage_days" name="days" value="30"', $html);
        $this->assertStringContainsString('id="percentage_diamonds" name="diamonds" value="50"', $html);
    }

    public function test_nothing_saved_shows_off_and_do_nothing(): void
    {
        $html = $this->page();
        $this->assertFalse($this->switchIsOn($html), 'no row is off, as the run reads it');
        $this->assertMatchesRegularExpression('/<option value="nothing"\s+selected/', $html);
    }
}
