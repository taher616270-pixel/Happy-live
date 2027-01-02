<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * "An old server": one that got the invitation permissions, the "Invitation Code" menu section with its two pages and the
 * invitation_code_date setting from the base seeders, before they moved into the feature. The base seeders no longer write
 * those rows, so a database built from them has one permission and no section; a test about adopting the old rows plants
 * them itself and takes back exactly what it planted (never a row that was there before it).
 */
trait PlantsAnOldInvitationServer
{
    /** @var array{permissions: list<int>, types: list<int>, menu: list<int>, configs: list<int>} types = permission ids whose admin type was planted */
    private array $planted = ['permissions' => [], 'types' => [], 'menu' => [], 'configs' => []];

    /** @var list<array<string, mixed>> */
    private array $panelRowsBefore = [];

    /** slug => [name, category] */
    private const OLD_SERVER_PERMISSIONS = [
        'browse-user-parent' => ['Browse user parent', 'Invitation Code'],
        'browse-invitation-code' => ['Browse invitation code', 'Invitation Code'],
        'browse-invitation-code-setting' => ['Browse invitation code setting', 'Invitation Code'],
        'edit-invitation-code-setting' => ['Edit invitation code setting', 'Invitation Code'],
        'invite-switch-users' => ['Invite switch users', 'users'],
        'invite-switch-hosts' => ['Invite switch hosts', 'Host Agencies'],
    ];

    protected function plantAnOldInvitationServer(): void
    {
        $this->panelRowsBefore = DB::table('feature_panel_rows')->where('feature_slug', 'invite_code')->get()->map(fn ($r) => (array) $r)->all();

        foreach (self::OLD_SERVER_PERMISSIONS as $slug => [$name, $category]) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            if ($id === null) {
                $id = DB::table('admin_permissions')->insertGetId([
                    'name' => $name, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'category' => $category,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->planted['permissions'][] = (int) $id;
            }
            if (! DB::table('permission_types')->where('permission_id', $id)->where('type', 'admin')->exists()) {
                DB::table('permission_types')->insert([
                    'permission_id' => $id, 'type' => 'admin', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->planted['types'][] = (int) $id;
            }
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Invitation Code')->whereNull('uri')->value('id');
        if ($section === null) {
            $order = (int) DB::table('admin_menu')->where('parent_id', 0)->max('order');
            $section = DB::table('admin_menu')->insertGetId([
                'parent_id' => 0, 'order' => $order + 1, 'title' => 'Invitation Code', 'icon' => 'fa-ticket', 'uri' => null,
                'permission' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->planted['menu'][] = (int) $section;
        }
        foreach ([['Invitations Log', 'parent-users', 'browse-user-parent', 1], ['Invitation Code Settings', 'invitation-code/settings', 'browse-invitation-code-setting', 2]] as [$title, $uri, $permission, $order]) {
            if (! DB::table('admin_menu')->where('uri', $uri)->exists()) {
                $this->planted['menu'][] = (int) DB::table('admin_menu')->insertGetId([
                    'parent_id' => $section, 'order' => $order, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri,
                    'permission' => $permission, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        if (! DB::table('configs')->where('name', 'invitation_code_date')->exists()) {
            $this->planted['configs'][] = (int) DB::table('configs')->insertGetId([
                'name' => 'invitation_code_date', 'value' => '0', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function takeBackTheOldInvitationServer(): void
    {
        $p = $this->planted;
        if ($p['permissions'] !== []) {
            DB::table('permission_types')->whereIn('permission_id', $p['permissions'])->delete();
            DB::table('admin_role_permissions')->whereIn('permission_id', $p['permissions'])->delete();
            DB::table('admin_permissions')->whereIn('id', $p['permissions'])->delete();
        }
        if ($p['types'] !== []) {
            DB::table('permission_types')->whereIn('permission_id', $p['types'])->where('type', 'admin')->delete();
        }
        if ($p['menu'] !== []) {
            DB::table('admin_menu')->whereIn('id', $p['menu'])->delete();
        }
        if ($p['configs'] !== []) {
            DB::table('configs')->whereIn('id', $p['configs'])->delete();
        }
        $this->planted = ['permissions' => [], 'types' => [], 'menu' => [], 'configs' => []];

        DB::table('feature_panel_rows')->where('feature_slug', 'invite_code')->delete();
        foreach ($this->panelRowsBefore as $row) {
            DB::table('feature_panel_rows')->insert($row);
        }
    }
}
