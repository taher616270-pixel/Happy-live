<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\AppFeature;
use App\Models\Admin as AdminAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Clean separation (owner, 2026-10-21): the invitation code touches no other feature than the ones its feature.json requires. Its one outward edge was the Levels feature
 * (the invited user's card showed his sender/receiver level badges through UserLevelHelper and eager-loaded senderLevel/receiverLevel);
 * the card is the invitation's own now and shows no level. The screen is opened with no level data at all.
 */
final class InvitationHasNoEdgeToAnotherFeatureTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_no_file_of_the_module_names_another_feature_or_the_level_ladder(): void
    {
        // the features this one declares it needs (feature.json "requires": "wallet@^1" is Modules\Wallet) are not "another feature"
        $mine = ['Invitation'];
        foreach ((array) (json_decode((string) file_get_contents(base_path('Modules/Invitation/feature.json')), true)['requires'] ?? []) as $need) {
            $slug = explode('@', (string) $need)[0];
            $dir = str_starts_with($slug, 'base:') ? null : \App\Features\ReleaseSigner::moduleFolderOf(base_path('Modules'), $slug);
            if ($dir !== null) {
                $mine[] = $dir;
            }
        }
        $allowed = implode('|', array_map(fn (string $dir) => preg_quote($dir, '/'), $mine));

        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Invitation'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            // this file names the level ladder in its own pattern
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), 'Migrations') || $file->getRealPath() === realpath(__FILE__) || $file->getFilename() === "InvitationCommissionRealPathsTest.php") {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            // a namespace of a feature this one does not require, or the level ladder reached through the base's helper / relations
            if (preg_match('/Modules\\\\(?!(?:' . $allowed . ')\\\\)\w+/', $src, $m) || preg_match('/UserLevelHelper|senderLevel|receiverLevel/', $src, $m)) {
                $offenders[] = $file->getFilename() . ': ' . $m[0];
            }
        }

        $this->assertSame([], $offenders);
    }

    private function actAsAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'heba-edge-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'E', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(AdminAccount::find($adminId), 'admin');

        AppFeature::query()->updateOrCreate(['slug' => 'invite_code'], ['name' => 'invite_code', 'status' => 1]);
        Cache::forget('app_feature_status_invite_code');
    }

    public function test_the_invited_users_operations_page_opens_with_a_card_and_no_level_badges(): void
    {
        if (! Schema::hasTable('user_code_invitations')) {
            $this->markTestSkipped('needs the invitation tables.');
        }
        $this->actAsAdmin();
        $inviter = User::factory()->create(['notification_id' => null]);
        $invitee = User::factory()->create(['notification_id' => null, 'name' => 'Heba Edge Invitee']);
        DB::table('user_code_invitations')->insert([
            'user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 120, 'user_percentage' => 6,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $page = $this->get('/admin/parent-users?name=operations&useer_operation_id=' . $invitee->id);

        $page->assertOk();
        $page->assertSee('Heba Edge Invitee');
        $page->assertSee('120.00');
        $page->assertDontSee("style='width:55px;'", false);
    }

    public function test_the_inviters_list_and_the_invitees_list_open(): void
    {
        $this->actAsAdmin();
        $inviter = User::factory()->create(['notification_id' => null]);
        $invitee = User::factory()->create(['notification_id' => null]);
        DB::table('user_code_invitations')->insert([
            'user_id' => $inviter->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/admin/parent-users')->assertOk();
        $this->get('/admin/parent-users?name=users&ids=' . $inviter->id)->assertOk();
    }
}
