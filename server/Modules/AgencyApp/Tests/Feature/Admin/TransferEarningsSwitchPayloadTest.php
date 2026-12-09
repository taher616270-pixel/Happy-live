<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The platform-wide switch "stop earnings transfer" is the settings row `transfer_salary` (the stored key keeps its name). Phase 4 renamed the (legacy-alias)
 * posted field to earnings_transfer_enabled and kept the old URI as a 308. An admin tab opened before the deploy still posts the OLD field
 * (transfer_salary=true), the 308 carries it to the new URI, and the action read only the new name: it defaulted to "off" and wrote '0', which (legacy-alias)
 * opened transfers for everybody. It now accepts both names and, with neither, refuses (422) and changes nothing.
 */
class TransferEarningsSwitchPayloadTest extends TestCase
{
    use IsolatesAppSettingsFile, ProvisionsAdminRbac, DatabaseTransactions;

    private const NEW = '/admin/send-request-transfer-earnings';

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-te-admin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA te admin', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function stored(): ?string
    {
        $this->app->forgetInstance(\App\Classes\AppSetting::class);

        $value = settings()->get('transfer_salary'); // legacy-alias

        return $value === null ? null : (string) $value;
    }

    private function seedSwitch(string $value): void
    {
        settings()->set('transfer_salary', $value); // legacy-alias
        $this->assertSame($value, $this->stored());
    }

    public function test_the_new_field_turns_the_switch_on_and_off(): void
    {
        $this->seedSwitch('0');
        $this->post(self::NEW, ['earnings_transfer_enabled' => 'true'])->assertOk();
        $this->assertSame('1', $this->stored());

        $this->post(self::NEW, ['earnings_transfer_enabled' => 'false'])->assertOk();
        $this->assertSame('0', $this->stored());
    }

    public function test_the_old_field_of_a_tab_opened_before_the_deploy_still_means_what_it_meant(): void
    {
        $this->seedSwitch('0');
        $this->post(self::NEW, ['transfer_salary' => 'true'])->assertOk(); // legacy-alias
        $this->assertSame('1', $this->stored(), 'the old payload must turn it ON, not fall through to off');

        $this->post(self::NEW, ['transfer_salary' => 'false'])->assertOk(); // legacy-alias
        $this->assertSame('0', $this->stored());
    }

    public function test_the_old_uri_with_the_old_payload_ends_the_same_way_through_the_308(): void
    {
        $response = $this->post('/admin/send-request-transfer-salary', ['transfer_salary' => 'true']); // legacy-alias

        $response->assertStatus(308);
        $this->assertSame(self::NEW, parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    public function test_a_payload_with_neither_field_is_refused_and_changes_nothing(): void
    {
        foreach (['1', '0'] as $before) {
            $this->seedSwitch($before);

            $this->postJson(self::NEW, [])->assertStatus(422);
            $this->postJson(self::NEW, ['something_else' => 'true'])->assertStatus(422);

            $this->assertSame($before, $this->stored(), "a missing field changed the switch from {$before}");
        }
    }

    public function test_the_new_field_wins_when_both_are_sent(): void
    {
        $this->seedSwitch('0');
        $this->post(self::NEW, ['earnings_transfer_enabled' => 'true', 'transfer_salary' => 'false'])->assertOk(); // legacy-alias

        $this->assertSame('1', $this->stored());
    }
}
