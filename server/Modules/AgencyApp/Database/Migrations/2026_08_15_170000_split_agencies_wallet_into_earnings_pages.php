<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-15: the old "Agencies Wallet" page (uri `sallaries`,
 * SallariesController — one page whose "Fields" sidebar toggles between a
 * hosts grid and an agencies grid via ?name=) is retired from the sidebar and
 * replaced by two dedicated earnings pages inside the Agencies section:
 *
 *   1. "Host Earnings" (uri `host-earnings`, HostEarningsController) —
 *      seated DIRECTLY AFTER the Hosts leaf (uri `ag/users`). Achievers only:
 *      user_sallaries rows of the filtered month with sallary > 0, hosts only
 *      (type_user = 1 — agency owners are type_user = 2 and also carry
 *      is_host = 1, the 08-15 Hosts-Target lesson). No cut_amount column:
 *      withdrawals are the wallet's concern.
 *
 *   2. "Host Agencies Earnings" (uri `host-agency-earnings`,
 *      HostAgencyEarningsController) — seated DIRECTLY AFTER the Host
 *      Agencies leaf (uri `agencies`). Agency, owner, month wallet earnings
 *      (agency_sallaries.sallary), achieving-hosts count.
 *
 * Order note: "Host Agencies Earnings" is inserted first (its anchor
 * `agencies` sits above `ag/users`), then the Hosts anchor is re-read so the
 * +1 shift is already reflected before "Host Earnings" lands after it.
 *
 * The old `sallaries` leaf is DELETED from admin_menu (bindings dropped);
 * the route and SallariesController stay live — sallaries_history and the
 * V2 salaries page link into that family, only the sidebar surface dies.
 *
 * Permissions: the two pages check browse-host-earnings /
 * browse-host-agency-earnings (MainController). PermissionTypeSeeder now
 * carries both keys, but it TRUNCATES permission tables, so it must never be
 * re-run on a live DB just for this — the rows are seeded here instead, and
 * granted to every role that already holds browse-users-Wallet (the old
 * wallet permission — identical audience).
 *
 * Menu visibility (rule from the 08-13 sidebar fix): new admin_menu rows are
 * bound in admin_role_menu to the '*' holders plus the demo view-only role,
 * mirroring 2026_08_15_150000_drop_manger_types_and_seed_badges_menu.
 *
 * Idempotent throughout. down() removes the two leaves + their bindings +
 * the two permissions, and re-seeds the old Agencies Wallet leaf at the tail
 * of the Salaries section (its historical home), bound to the same roles.
 */
return new class extends Migration
{
    private const LEAVES = [
        // uri => [title (lang key), anchor uri inside the Agencies section]
        'host-agency-earnings' => ['Host Agencies Earnings', 'agencies'],
        'host-earnings'        => ['Host Earnings', 'ag/users'],
    ];

    private const PERMISSIONS = [
        'browse-host-earnings'        => 'Browse host earnings',
        'browse-host-agency-earnings' => 'Browse host agency earnings',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        $sectionId = $this->agenciesSectionId();
        if ($sectionId === null) {
            return;
        }

        $roleIds = $this->visibleRoleIds();

        foreach (self::LEAVES as $uri => [$title, $anchorUri]) {
            $existing = DB::table('admin_menu')
                ->where('parent_id', $sectionId)
                ->where('uri', $uri)
                ->first();

            if ($existing) {
                $this->bindRoles($existing->id, $roleIds);
                continue;
            }

            $anchor = DB::table('admin_menu')
                ->where('parent_id', $sectionId)
                ->where('uri', $anchorUri)
                ->orderBy('id')
                ->first();

            $targetOrder = $anchor
                ? ((int) $anchor->order + 1)
                : ((int) DB::table('admin_menu')->where('parent_id', $sectionId)->max('order') + 1);

            DB::table('admin_menu')
                ->where('parent_id', $sectionId)
                ->where('order', '>=', $targetOrder)
                ->increment('order');

            $menuId = DB::table('admin_menu')->insertGetId([
                'parent_id'  => $sectionId,
                'order'      => $targetOrder,
                'title'      => $title,
                'icon'       => '•',
                'uri'        => $uri,
                'permission' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->bindRoles($menuId, $roleIds);
        }

        $this->removeSallariesLeaf();
        $this->seedPermissions();
    }

    public function down(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        foreach (array_keys(self::LEAVES) as $uri) {
            $rows = DB::table('admin_menu')->where('uri', $uri)->get();
            foreach ($rows as $row) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->where('menu_id', $row->id)->delete();
                }
                DB::table('admin_menu')->where('id', $row->id)->delete();
            }
        }

        $this->restoreSallariesLeaf();
        $this->removePermissions();
    }

    private function agenciesSectionId(): ?int
    {
        return DB::table('admin_menu')
            ->where('parent_id', 0)
            ->where('title', 'Agencies')
            ->whereNull('uri')
            ->value('id');
    }

    private function removeSallariesLeaf(): void
    {
        $rows = DB::table('admin_menu')->where('uri', 'sallaries')->get();

        foreach ($rows as $row) {
            if (Schema::hasTable('admin_role_menu')) {
                DB::table('admin_role_menu')->where('menu_id', $row->id)->delete();
            }
            DB::table('admin_menu')->where('id', $row->id)->delete();
        }
    }

    private function restoreSallariesLeaf(): void
    {
        if (DB::table('admin_menu')->where('uri', 'sallaries')->exists()) {
            return;
        }

        // Historical home: the Salaries section, first leaf. Fall back to a
        // root row if a client dropped the section.
        $sectionId = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->where('title', 'Salaries')
            ->whereNull('uri')
            ->value('id') ?? 0;

        $menuId = DB::table('admin_menu')->insertGetId([
            'parent_id'  => $sectionId,
            'order'      => (int) DB::table('admin_menu')->where('parent_id', $sectionId)->max('order') + 1,
            'title'      => 'Agencies Wallet',
            'icon'       => $sectionId ? '•' : 'fa-money',
            'uri'        => 'sallaries',
            'permission' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->bindRoles($menuId, $this->visibleRoleIds());
    }

    private function seedPermissions(): void
    {
        if (!Schema::hasTable('admin_permissions')) {
            return;
        }

        // Same audience as the old wallet page.
        $grantRoleIds = [];
        if (Schema::hasTable('admin_role_permissions')) {
            $oldWalletId = DB::table('admin_permissions')
                ->where('slug', 'browse-users-Wallet')
                ->value('id');
            if ($oldWalletId) {
                $grantRoleIds = DB::table('admin_role_permissions')
                    ->where('permission_id', $oldWalletId)
                    ->pluck('role_id')
                    ->all();
            }
        }

        foreach (self::PERMISSIONS as $slug => $name) {
            DB::table('admin_permissions')->updateOrInsert(
                ['slug' => $slug],
                [
                    'name'       => $name,
                    'category'   => 'Host Agencies',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            if (Schema::hasTable('permission_types')) {
                DB::table('permission_types')->updateOrInsert(
                    ['permission_id' => $permissionId, 'type' => 'admin'],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }

            if (Schema::hasTable('admin_role_permissions')) {
                foreach ($grantRoleIds as $roleId) {
                    DB::table('admin_role_permissions')->updateOrInsert(
                        ['role_id' => $roleId, 'permission_id' => $permissionId],
                        ['created_at' => now(), 'updated_at' => now()]
                    );
                }
            }
        }
    }

    private function removePermissions(): void
    {
        if (!Schema::hasTable('admin_permissions')) {
            return;
        }

        $ids = DB::table('admin_permissions')
            ->whereIn('slug', array_keys(self::PERMISSIONS))
            ->pluck('id')
            ->all();

        if (empty($ids)) {
            return;
        }

        if (Schema::hasTable('admin_role_permissions')) {
            DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
        }
        if (Schema::hasTable('permission_types')) {
            DB::table('permission_types')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('admin_permissions')->whereIn('id', $ids)->delete();
    }

    /**
     * Super-admin roles (holders of '*', resolved dynamically) plus the demo
     * view-only role — the same audience every recent menu migration targets.
     */
    private function visibleRoleIds(): array
    {
        $ids = [];

        if (Schema::hasTable('admin_role_permissions') && Schema::hasTable('admin_permissions')) {
            $ids = DB::table('admin_role_permissions as rp')
                ->join('admin_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('p.slug', '*')
                ->pluck('rp.role_id')
                ->all();
        }

        if (empty($ids) && Schema::hasTable('admin_roles')) {
            $ids = DB::table('admin_roles')
                ->whereIn('slug', ['developer', 'admin', 'administrator'])
                ->pluck('id')
                ->all();
        }

        if (Schema::hasTable('admin_roles')) {
            $demo = DB::table('admin_roles')->where('slug', 'demo-viewer')->value('id');
            if ($demo) {
                $ids[] = $demo;
            }
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function bindRoles(int $menuId, array $roleIds): void
    {
        if (empty($roleIds) || !Schema::hasTable('admin_role_menu')) {
            return;
        }

        foreach ($roleIds as $roleId) {
            $exists = DB::table('admin_role_menu')
                ->where('role_id', $roleId)
                ->where('menu_id', $menuId)
                ->exists();

            if (!$exists) {
                DB::table('admin_role_menu')->insert([
                    'role_id'    => $roleId,
                    'menu_id'    => $menuId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};