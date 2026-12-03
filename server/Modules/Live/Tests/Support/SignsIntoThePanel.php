<?php

namespace Modules\Live\Tests\Support;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * What the live-rooms panel tests share: a platform admin, a region or country manager holding exactly the slugs its type gets from the seeder,
 * a country, and a stream with its owner (used on a RegressionTestCase, which brings adminRoleId() and makeUser()).
 */
trait SignsIntoThePanel
{
    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'QA-LR-' . uniqid(),
            'e_name' => 'QA-LR-EN-' . uniqid(),
            'status' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * One stream owned by an account in $countryId; $viewers people are watching it.
     *
     * @return array{id:int,title:string,owner:string}
     */
    private function seedStream(int $countryId, bool $onAir = true, int $viewers = 0, array $overrides = []): array
    {
        $suffix = uniqid();
        $ownerName = 'QALROWNER' . $suffix;
        $owner = $this->makeUser(['name' => $ownerName]);
        // users.uid is UNIQUE; country_id goes through the query builder because the lists scope on it and the model's fillable does not carry it
        DB::table('users')->where('id', $owner->id)->update(['uid' => 900000000 + $owner->id, 'country_id' => $countryId]);

        $title = 'QALIVESTREAM' . $suffix;
        $id = (int) DB::table('f_live__streams')->insertGetId($overrides + [
            'owner_id' => $owner->id,
            'numid' => '9' . $owner->id . random_int(1000, 9999),
            'title' => $title,
            'status' => 1,
            'is_live' => $onAir ? 1 : 0,
            'pin' => 1,
            'session' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        for ($i = 0; $i < $viewers; $i++) {
            DB::table('live_session_viewers')->insert(['room_id' => $id, 'user_id' => $this->makeUser()->id, 'created_at' => now()]);
        }

        return ['id' => $id, 'title' => $title, 'owner' => $ownerName];
    }

    /**
     * The /admin group carries laravel-admin's route permission middleware, and its denial path is Pjax::respond(), which ends the process
     * (`exit`): without a matching permission row the test dies mid-run and reads as a pass. Hence the http_path='*' row.
     */
    private function loginAsPlatformAdmin(): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-lr-admin-' . $suffix,
            'password' => bcrypt('x'),
            'name' => 'QA-LR-ADMIN',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . $suffix,
            'slug' => '*-' . $suffix,
            'http_method' => '',
            'http_path' => '*',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /**
     * A portal manager holding exactly the given slugs - not the administrator role, which short-circuits both Permission::check and the RBAC guard.
     * The role slug is unique per call so the shared seeded roles keep their real permission sets.
     */
    private function loginAsScopedPortalManager(string $type, array $permissionSlugs, int $countryId): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-lr-' . $type . '-' . $suffix,
            'password' => bcrypt('x'),
            'name' => 'QA-LR-' . strtoupper($type),
            'type' => $type,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-lr-' . $type . '-' . $suffix, ['name' => 'QA LR ' . $type]);

        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($permissionSlugs as $slug) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $this->permissionId($slug), 'created_at' => now(), 'updated_at' => now()]);
        }

        if ($type === 'region') {
            $regionId = DB::table('regions')->insertGetId(['name' => 'QA-LR-REGION-' . $suffix, 'manager_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** admin_permissions.slug is UNIQUE and the seeder ships these; reuse, insert only if absent. */
    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        return $existing ? (int) $existing : (int) DB::table('admin_permissions')->insertGetId([
            'name' => $slug,
            'slug' => $slug,
            'http_method' => '',
            'http_path' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
