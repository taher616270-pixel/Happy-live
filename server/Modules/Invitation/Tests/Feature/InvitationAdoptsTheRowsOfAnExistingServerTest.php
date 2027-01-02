<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Features\PanelMenuGate;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;
use Modules\Invitation\Tests\Support\PlantsAnOldInvitationServer;
use Tests\TestCase;

/**
 * A server that already has the invitation menu rows and permissions (written by the base seeders before they moved into
 * the feature) must not lose them. The module's own migration records those rows as the feature's, and from then on
 *  - PermissionTypeSeeder, which truncates permission_types, gets the admin types of the six permissions back
 *    (they stay in the role editor and in the roles that were saved), and
 *  - the menu gate hides the section and its two pages while the module is switched off.
 *
 * Runs the real seeder without a transaction (it TRUNCATEs), like FeaturePermissionsSurviveTheSeederTest; every row it needs
 * already exists and is put back as it was found.
 */
final class InvitationAdoptsTheRowsOfAnExistingServerTest extends TestCase
{
    use PlantsAnOldInvitationServer;

    private const SLUG = 'invite_code';

    private const PERMISSIONS = [
        'browse-user-parent', 'browse-invitation-code', 'browse-invitation-code-setting',
        'edit-invitation-code-setting', 'invite-switch-users', 'invite-switch-hosts',
    ];

    private string $statuses = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->plantAnOldInvitationServer();
    }

    protected function tearDown(): void
    {
        $this->takeBackTheOldInvitationServer();
        PanelMenuGate::useDefault(null);
        if ($this->statuses !== '') {
            @unlink($this->statuses);
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Invitation/Database/Migrations/2026_10_18_100000_record_the_invitation_panel_rows_that_already_exist.php');
    }

    private function typed(): array
    {
        return DB::table('permission_types')->join('admin_permissions', 'admin_permissions.id', '=', 'permission_types.permission_id')
            ->whereIn('admin_permissions.slug', self::PERMISSIONS)->where('permission_types.type', 'admin')->orderBy('admin_permissions.slug')->pluck('admin_permissions.slug')->all();
    }

    public function test_the_rows_an_old_server_has_keep_their_types_through_the_seeder_and_the_menu_hides_with_the_module(): void
    {
        $expected = self::PERMISSIONS;
        sort($expected);
        $this->assertSame($expected, $this->typed(), 'precondition: the test database has the six permissions typed');

        // the old server: the rows exist, nothing records them as the feature's
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
        $this->migration()->up();

        (new PermissionTypeSeeder())->run();
        $this->assertSame($expected, $this->typed(), 'after the seeder emptied permission_types the recorded permissions are typed again');

        $this->statuses = tempnam(sys_get_temp_dir(), 'statuses');
        $all = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        $section = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Invitation Code')->whereNull('uri')->value('id');
        $leaf = DB::table('admin_menu')->where('uri', 'parent-users')->first(['id', 'uri']);

        file_put_contents($this->statuses, json_encode(['Invitation' => false] + $all));
        $off = new PanelMenuGate(base_path('Modules'), $this->statuses);
        $this->assertTrue($off->hides(['id' => $section, 'title' => 'Invitation Code', 'uri' => '']), 'the section hides while the module is off');
        $this->assertTrue($off->hides(['id' => (int) $leaf->id, 'uri' => 'parent-users']), 'and so does a page of it');

        file_put_contents($this->statuses, json_encode(['Invitation' => true] + $all));
        $on = new PanelMenuGate(base_path('Modules'), $this->statuses);
        $this->assertFalse($on->hides(['id' => $section, 'title' => 'Invitation Code', 'uri' => '']), 'and shows again when it is back');
    }

    public function test_the_base_row_that_sits_on_a_recorded_id_is_not_hidden(): void
    {
        $this->migration()->up();
        $this->statuses = tempnam(sys_get_temp_dir(), 'statuses');
        file_put_contents($this->statuses, json_encode(['Invitation' => false] + json_decode((string) file_get_contents(base_path('modules_statuses.json')), true)));
        $section = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Invitation Code')->whereNull('uri')->value('id');

        $gate = new PanelMenuGate(base_path('Modules'), $this->statuses);

        $this->assertFalse($gate->hides(['id' => $section, 'title' => 'Some Other Section', 'uri' => '']), 'a different row on that id (seeders reuse ids) is not the feature\'s');
    }
}
