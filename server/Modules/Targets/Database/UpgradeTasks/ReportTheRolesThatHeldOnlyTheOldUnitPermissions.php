<?php

namespace Modules\Targets\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The old unit screen is retired (targets 1.4.0): its permissions (browse/create/edit-unit-target) are no longer offered and the pages that
 * replaced it check agencies.browse-target-settings / agencies.edit-target-settings. A role that held an old one without the new one has lost
 * the unit price. Granting the new ones would widen the role (they open the levels, the system and the settings too, and edit is the ladder:
 * money), so nothing is granted here : the roles are written to the log (as an error, so a server that logs errors only keeps it) to
 * read after the update; each role is then decided in the role editor. Reads only; a role that holds '*' is not listed.
 */
class ReportTheRolesThatHeldOnlyTheOldUnitPermissions implements FeatureUpgradeTask
{
    /** an old permission => the new ones its holder needs to keep what it had */
    public const NEEDS = [
        'browse-unit-target' => ['agencies.browse-target-settings'],
        'create-unit-target' => ['agencies.browse-target-settings', 'agencies.edit-target-settings'],
        'edit-unit-target' => ['agencies.browse-target-settings', 'agencies.edit-target-settings'],
    ];

    public function run(): int
    {
        $roles = $this->roles();
        if ($roles === []) {
            return 0;
        }

        $lines = array_map(fn (array $r) => "{$r['role']} ({$r['name']}): held " . implode(', ', $r['held']) . '; lacks ' . implode(', ', $r['lacks']), $roles);
        Log::error('targets: roles that held the retired unit-target permissions without the target settings ones (nothing was changed; grant them in the role editor if wanted): ' . implode(' | ', $lines));

        return count($roles);
    }

    /**
     * @return list<array{role:string,name:string,held:list<string>,lacks:list<string>}> the roles to decide, by slug
     */
    public function roles(): array
    {
        if (! Schema::hasTable('admin_roles') || ! Schema::hasTable('admin_role_permissions') || ! Schema::hasTable('admin_permissions')) {
            return [];
        }

        $slugs = array_values(array_unique(array_merge(array_keys(self::NEEDS), array_merge(...array_values(self::NEEDS)), ['*'])));
        $held = DB::table('admin_role_permissions as rp')
            ->join('admin_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('p.slug', $slugs)
            ->get(['rp.role_id', 'p.slug']);

        $byRole = [];
        foreach ($held as $row) {
            $byRole[(int) $row->role_id][(string) $row->slug] = true;
        }

        $out = [];
        foreach ($byRole as $roleId => $has) {
            if (isset($has['*'])) {
                continue;
            }
            $old = array_values(array_filter(array_keys(self::NEEDS), fn (string $s) => isset($has[$s])));
            if ($old === []) {
                continue;
            }
            $needed = array_values(array_unique(array_merge(...array_map(fn (string $s) => self::NEEDS[$s], $old))));
            $lacks = array_values(array_filter($needed, fn (string $s) => ! isset($has[$s])));
            if ($lacks === []) {
                continue;
            }
            $role = DB::table('admin_roles')->where('id', $roleId)->first(['slug', 'name']);
            if ($role === null) {
                continue;
            }
            $out[] = ['role' => (string) $role->slug, 'name' => (string) $role->name, 'held' => $old, 'lacks' => $lacks];
        }
        usort($out, fn (array $a, array $b) => strcmp($a['role'], $b['role']));

        return $out;
    }
}
