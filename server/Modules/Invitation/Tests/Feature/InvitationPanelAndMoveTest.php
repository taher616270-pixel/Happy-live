<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Features\FeatureRegistry;
use App\Features\PanelSlotsApplier;
use App\Models\AppFeature;
use App\Models\User;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Modules\Invitation\Entities\UserCodeInvitation;
use Modules\Invitation\Entities\UserEarnInvitation;
use Modules\Invitation\Jobs\ApplyChargeInvitationCommissionJob;
use App\Models\Admin as AdminAccount;
use Modules\Invitation\Tests\Support\PlantsAnOldInvitationServer;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Step 1 / I2: the invitation feature carries its own panel (menu, permissions, settings, screens), its classes live in the
 * module, and what used to be the base's behaviour survives the move: the same rows a fresh install used to get from the
 * seeders, the same relation names on User, jobs queued under the old class name, and the screens closing with the feature.
 */
final class InvitationPanelAndMoveTest extends TestCase
{
    use DatabaseTransactions;
    use PlantsAnOldInvitationServer;
    use ProvisionsAdminRbac;

    private const SLUG = 'invite_code';

    /** slug => [name, category]: exactly what PermissionTypeSeeder wrote for the invitation permissions before the move */
    private const PERMISSIONS = [
        'browse-user-parent' => ['Browse user parent', 'Invitation Code'],
        'browse-invitation-code' => ['Browse invitation code', 'Invitation Code'],
        'browse-invitation-code-setting' => ['Browse invitation code setting', 'Invitation Code'],
        'edit-invitation-code-setting' => ['Edit invitation code setting', 'Invitation Code'],
        'invite-switch-users' => ['Invite switch users', 'users'],
        'invite-switch-hosts' => ['Invite switch hosts', 'Host Agencies'],
    ];

    private function manifest(): array
    {
        $manifest = FeatureRegistry::make()->refresh()->get(self::SLUG);
        $this->assertNotNull($manifest, 'the invitation feature must load (a changed module needs feature:catalogue invite_code --sign)');

        return $manifest;
    }

    /** a server that never had the invitation rows */
    private function wipeThePanelRows(): void
    {
        $ids = DB::table('admin_permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->pluck('id');
        DB::table('permission_types')->whereIn('permission_id', $ids)->delete();
        DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('admin_permissions')->whereIn('id', $ids)->delete();
        DB::table('admin_menu')->whereIn('uri', ['parent-users', 'invitation-code/settings'])->delete();
        DB::table('admin_menu')->where('title', 'Invitation Code')->whereNull('uri')->delete();
        DB::table('configs')->where('name', 'invitation_code_date')->delete();
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
    }

    public function test_a_fresh_install_plants_what_the_seeders_used_to(): void
    {
        $this->wipeThePanelRows();
        $manifest = $this->manifest();

        $new = (new PanelSlotsApplier())->apply($manifest, self::SLUG);

        $this->assertSame(['menu' => 3, 'permissions' => 6, 'settings' => 1], $new);
        foreach (self::PERMISSIONS as $slug => [$name, $category]) {
            $row = DB::table('admin_permissions')->where('slug', $slug)->first();
            $this->assertNotNull($row, $slug);
            $this->assertSame([$name, $category], [$row->name, $row->category], $slug);
            $this->assertSame(['admin'], DB::table('permission_types')->where('permission_id', $row->id)->pluck('type')->all(), $slug);
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Invitation Code')->first();
        $this->assertSame('fa-ticket', $section->icon);
        $anchor = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Achievements')->first();
        if ($anchor !== null) {
            $this->assertSame((int) $anchor->order + 1, (int) $section->order, 'the section sits right after Achievements, where the seeder put it');
        }
        $leaves = DB::table('admin_menu')->where('parent_id', $section->id)->orderBy('order')->get(['title', 'uri', 'permission']);
        $this->assertSame(
            [['Invitations Log', 'parent-users', 'browse-user-parent'], ['Invitation Code Settings', 'invitation-code/settings', 'browse-invitation-code-setting']],
            $leaves->map(fn ($l) => [$l->title, $l->uri, $l->permission])->all()
        );
        $this->assertSame('0', (string) DB::table('configs')->where('name', 'invitation_code_date')->value('value'));

        $again = (new PanelSlotsApplier())->apply($manifest, self::SLUG);
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'settings' => 0], $again, 'installing twice plants nothing twice');
    }

    public function test_the_record_migration_claims_the_rows_that_exist_and_creates_nothing(): void
    {
        $migration = require base_path('Modules/Invitation/Database/Migrations/2026_10_18_100000_record_the_invitation_panel_rows_that_already_exist.php');
        $this->plantAnOldInvitationServer();
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
        $permissions = DB::table('admin_permissions')->count();
        $menu = DB::table('admin_menu')->count();

        $migration->up();
        $migration->up();

        $recorded = DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->get()->mapWithKeys(fn ($r) => [$r->kind . ':' . $r->ref_key => $r->ref_id])->all();
        $this->assertCount(9, $recorded, 'six permissions, the section and its two leaves, once each');
        foreach (self::PERMISSIONS as $slug => $_) {
            $this->assertSame((int) DB::table('admin_permissions')->where('slug', $slug)->value('id'), (int) $recorded["permission:{$slug}"], $slug);
        }
        $this->assertSame((int) DB::table('admin_menu')->where('uri', 'parent-users')->value('id'), (int) $recorded['menu:parent-users']);
        $this->assertSame((int) DB::table('admin_menu')->where('uri', 'invitation-code/settings')->value('id'), (int) $recorded['menu:invitation-code/settings']);
        $this->assertSame((int) DB::table('admin_menu')->where('title', 'Invitation Code')->whereNull('uri')->value('id'), (int) $recorded['menu:section:Invitation Code']);
        $this->assertSame([$permissions, $menu], [DB::table('admin_permissions')->count(), DB::table('admin_menu')->count()], 'it records, it never creates a row');

        $this->wipeThePanelRows();
        $migration->up();
        $this->assertSame(0, DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(), 'a row that is not there is not recorded');
    }

    public function test_the_money_settings_are_not_declared_by_the_feature(): void
    {
        $keys = array_column($this->manifest()['slots']['panel_settings'], 'key');

        $this->assertSame(['invitation_code_date'], $keys);
        foreach (['earn_from_invitation', 'invitation_withdrawal_limit'] as $money) {
            $this->assertNotContains($money, $keys, 'a feature cannot seed a money setting');
        }
    }

    public function test_the_base_seeders_no_longer_carry_the_invitation_rows(): void
    {
        $tree = json_encode(AdminMenuRebuildSeeder::tree());

        $this->assertStringNotContainsString('Invitation Code', $tree);
        $this->assertStringNotContainsString('parent-users', $tree);
        $this->assertStringNotContainsString('invitation-code', $tree);
        $this->assertFalse(method_exists(AdminMenuRebuildSeeder::class, 'invitationSection'));
        $map = (new \ReflectionClassConstant(AdminMenuRebuildSeeder::class, 'URI_PERMISSION'))->getValue();
        $this->assertArrayNotHasKey('parent-users', $map);
        $this->assertArrayNotHasKey('invitation-code/settings', $map);
    }

    public function test_the_user_relations_keep_their_names_and_their_keys(): void
    {
        $user = new User();

        $own = $user->userCodeInvite();
        $this->assertInstanceOf(HasMany::class, $own);
        $this->assertInstanceOf(UserCodeInvitation::class, $own->getRelated());
        $this->assertSame('user_code_invitations.user_id', $own->getQualifiedForeignKeyName());

        $earn = $user->codeInvitationsEarn();
        $this->assertInstanceOf(HasMany::class, $earn);
        $this->assertInstanceOf(UserEarnInvitation::class, $earn->getRelated());
        $this->assertSame('user_earn_invitations.parent_id', $earn->getQualifiedForeignKeyName());

        $pivot = $user->codeInvitations();
        $this->assertInstanceOf(BelongsToMany::class, $pivot);
        $this->assertSame('user_code_invitations', $pivot->getTable());
        $this->assertSame(['updated_at'], $pivot->getPivotColumns());
        $this->assertSame(['user_id', 'id'], [$pivot->getForeignPivotKeyName(), $pivot->getRelatedPivotKeyName()]);
        $this->assertStringContainsString('user_code_invitations', User::query()->has('codeInvitations')->withCount('userCodeInvite')->toSql(), 'has() and withCount() build on the resolved relations');
    }

    public function test_a_job_queued_under_the_old_class_name_still_runs_as_the_module_job(): void
    {
        $old = 'App\\Jobs\\ApplyChargeInvitationCommissionJob';
        $job = new ApplyChargeInvitationCommissionJob(7, 100, 55);
        $payload = str_replace(
            'O:' . strlen(ApplyChargeInvitationCommissionJob::class) . ':"' . ApplyChargeInvitationCommissionJob::class . '"',
            'O:' . strlen($old) . ':"' . $old . '"',
            serialize($job)
        );

        $this->assertTrue(class_exists($old), 'the old name resolves');
        $this->assertStringContainsString($old, $payload);
        $revived = unserialize($payload);
        $this->assertInstanceOf(ApplyChargeInvitationCommissionJob::class, $revived);
        $this->assertSame([7, 55], [$revived->receiverId, $revived->chargeId]);
    }

    public function test_failed_jobs_written_under_the_old_name_are_still_kept_by_the_prune(): void
    {
        $when = now()->subDays(60);
        $row = fn (string $uid, string $class) => [
            'uuid' => $uid, 'connection' => 'database', 'queue' => 'wallet', 'exception' => 'x', 'failed_at' => $when,
            'payload' => json_encode(['displayName' => $class, 'data' => ['commandName' => $class, 'command' => 'O:1:"x":0:{}']]),
        ];
        DB::table('failed_jobs')->insert([
            $row('irene-i2-old-name', 'App\\Jobs\\ApplyChargeInvitationCommissionJob'),
            $row('irene-i2-new-name', ApplyChargeInvitationCommissionJob::class),
            $row('irene-i2-unrelated', 'App\\Jobs\\ConvertImageToWebPJob'),
        ]);

        Artisan::call('queue:prune-failed-keeping-records', ['--hours' => 1]);

        $left = DB::table('failed_jobs')->whereIn('uuid', ['irene-i2-old-name', 'irene-i2-new-name', 'irene-i2-unrelated'])->pluck('uuid')->all();
        sort($left);
        $this->assertSame(['irene-i2-new-name', 'irene-i2-old-name'], $left, 'money rows stay under either name; the harmless one is pruned');
    }

    public function test_the_old_settings_address_has_no_page_of_its_own_any_more(): void
    {
        $this->assertFalse(View::exists('invitation::inviteCode'), 'its form wrote to the wrong store and is gone');
        $this->assertFalse(View::exists('inviteCode'));
        $this->assertFileDoesNotExist(base_path('Modules/Invitation/Resources/views/inviteCode.blade.php'));
    }

    public function test_an_admin_opens_the_invitation_screens_while_the_switch_is_open_and_not_once_it_is_closed(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'irene-i2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'I2', 'type' => 'employee',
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

        AppFeature::query()->updateOrCreate(['slug' => self::SLUG], ['name' => self::SLUG, 'status' => 1]);
        Cache::forget('app_feature_status_' . self::SLUG);
        foreach (['/admin/invitation-code/settings', '/admin/parent-users'] as $uri) {
            $this->assertSame(200, $this->get($uri)->getStatusCode(), "{$uri} opens while the feature is open");
        }
        $old = $this->get('/admin/invitation-code');
        $this->assertSame(301, $old->getStatusCode(), 'the old address forwards');
        $this->assertStringEndsWith('/admin/invitation-code/settings', $old->headers->get('Location'));

        AppFeature::query()->updateOrCreate(['slug' => self::SLUG], ['name' => self::SLUG, 'status' => 0]);
        Cache::forget('app_feature_status_' . self::SLUG);
        foreach (['/admin/invitation-code', '/admin/invitation-code/settings', '/admin/parent-users'] as $uri) {
            $this->assertSame(403, $this->get($uri)->getStatusCode(), "{$uri} is refused once it is closed");
        }
    }

    public function test_the_user_row_button_is_drawn_on_the_hosts_screen_too(): void
    {
        $screens = (function () {
            return array_map(fn ($b) => $b['screens'], array_filter(self::$buttons, fn ($b) => $b['owner'] === 'invitation'));
        })->bindTo(null, \App\Admin\Support\UserRowActions::class)();

        $this->assertSame(['invite-switch' => ['users', 'hosts']], $screens);
    }

    public function test_closing_the_switch_closes_every_invitation_screen_and_opening_it_does_not(): void
    {
        $cases = [['GET', '/admin/parent-users'], ['GET', '/admin/invitation-code/settings'], ['GET', '/admin/invitation-code'], ['POST', '/admin/send-request-invite-code']];

        AppFeature::query()->updateOrCreate(['slug' => self::SLUG], ['name' => self::SLUG, 'status' => 0]);
        Cache::forget('app_feature_status_' . self::SLUG);
        foreach ($cases as [$verb, $uri]) {
            $this->call($verb, $uri)->assertForbidden();
        }

        AppFeature::query()->updateOrCreate(['slug' => self::SLUG], ['name' => self::SLUG, 'status' => 1]);
        Cache::forget('app_feature_status_' . self::SLUG);
        foreach ($cases as [$verb, $uri]) {
            $this->assertNotSame(403, $this->call($verb, $uri)->getStatusCode(), "{$verb} {$uri} is open again");
        }
    }
}
