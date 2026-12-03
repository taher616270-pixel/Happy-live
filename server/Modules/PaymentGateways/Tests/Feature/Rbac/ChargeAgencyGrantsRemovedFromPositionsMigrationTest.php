<?php

namespace Modules\PaymentGateways\Tests\Feature\Rbac;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The charge agency is the platform admin's alone: the migration 2026_11_12_200000 removes the create / edit / switch grants of a charge agency from
 * the roles of a region, a country and their assistants (the base role by its slug and a custom role by its type) and from the accounts of those
 * positions that hold one directly, writes every removed link to a kept backup table first, and leaves everything else alone: the other permissions of
 * the same role, the grants of the platform admin's roles and of an employee account. A second run finds nothing.
 */
class ChargeAgencyGrantsRemovedFromPositionsMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const BACKUP = 'payment_gateways_removed_agency_grants_1112';

    protected function setUp(): void
    {
        parent::setUp();
        // the backup table is created by the migration; DDL ends a transaction, so it must already exist before the fixtures of a test are written
        if (! Schema::hasTable(self::BACKUP)) {
            DB::rollBack();
            Schema::create(self::BACKUP, function ($table) {
                $table->id();
                $table->string('holder', 12);
                $table->unsignedBigInteger('holder_id');
                $table->unsignedBigInteger('permission_id');
                $table->string('permission_slug', 191);
                $table->timestamp('removed_at')->nullable();
            });
            DB::beginTransaction();
        }
    }

    private function migration(): object
    {
        return require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_12_200000_charge_agencies_are_the_platform_admins_only.php');
    }

    private function permission(string $slug): int
    {
        DB::table('admin_permissions')->updateOrInsert(['slug' => $slug], ['name' => substr($slug, 0, 50), 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('admin_permissions')->where('slug', $slug)->value('id');
    }

    private function role(string $slug, string $type): int
    {
        DB::table('admin_roles')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('admin_roles')->where('slug', $slug)->value('id');
    }

    private function grant(int $role, int $permission): void
    {
        DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $role, 'permission_id' => $permission], ['created_at' => now(), 'updated_at' => now()]);
    }

    private function account(string $type): int
    {
        return (int) DB::table('admin_users')->insertGetId(['email' => 'cg_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'cg', 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function has(int $role, int $permission): bool
    {
        return DB::table('admin_role_permissions')->where('role_id', $role)->where('permission_id', $permission)->exists();
    }

    public function test_the_grants_leave_the_positions_and_stay_with_everyone_else_and_every_removed_link_is_kept(): void
    {
        $create = $this->permission('create-shipping-agency');
        $edit = $this->permission('edit-shipping-agency');
        $switch = $this->permission('switches-switch-shipping-agency');
        $browse = $this->permission('browse-shipping-agency');

        $country = $this->role('country', 'admin');             // the base role is found by its slug
        $region = $this->role('region', 'admin');
        $subCountry = $this->role('sc-' . substr(uniqid(), -8), 'sub_country');   // a custom role is found by its type
        $subRegion = $this->role('sr-' . substr(uniqid(), -8), 'sub_region');
        $platform = $this->role('pl-' . substr(uniqid(), -8), 'admin');

        $positions = [$country, $region, $subCountry, $subRegion];
        foreach (array_merge($positions, [$platform]) as $role) {
            foreach ([$create, $edit, $switch, $browse] as $permission) {
                $this->grant($role, $permission);
            }
        }

        $countryAccount = $this->account('country');
        $employee = $this->account('employee');
        foreach ([$countryAccount, $employee] as $user) {
            DB::table('admin_user_permissions')->insert(['user_id' => $user, 'permission_id' => $create, 'created_at' => now(), 'updated_at' => now()]);
        }

        $before = DB::table(self::BACKUP)->count();
        $lastId = (int) DB::table(self::BACKUP)->max('id');
        $this->migration()->up();

        foreach ($positions as $role) {
            foreach ([$create, $edit, $switch] as $permission) {
                $this->assertFalse($this->has($role, $permission), 'a position kept a charge agency write grant');
            }
            $this->assertTrue($this->has($role, $browse), 'the view grant of the same role stays');
        }
        foreach ([$create, $edit, $switch, $browse] as $permission) {
            $this->assertTrue($this->has($platform, $permission), 'the platform admin role keeps all of them');
        }
        $this->assertFalse(DB::table('admin_user_permissions')->where('user_id', $countryAccount)->where('permission_id', $create)->exists());
        $this->assertTrue(DB::table('admin_user_permissions')->where('user_id', $employee)->where('permission_id', $create)->exists(), 'an employee account is not a position');

        $kept = DB::table(self::BACKUP)->where('id', '>', 0)->count() - $before;

        // every removed link is in the backup EXACTLY: holder, holder id AND permission id (a wrong permission id would make the restore put back another grant)
        $expected = [];
        foreach ($positions as $role) {
            foreach ([$create, $edit, $switch] as $permission) {
                $expected[] = "role|{$role}|{$permission}";
            }
        }
        $expected[] = "account|{$countryAccount}|{$create}";
        $found = DB::table(self::BACKUP)->where('id', '>', $lastId)->where(fn ($q) => $q->where(fn ($r) => $r->where('holder', 'role')->whereIn('holder_id', $positions))->orWhere(fn ($r) => $r->where('holder', 'account')->where('holder_id', $countryAccount)))->get()->map(fn ($r) => "{$r->holder}|{$r->holder_id}|{$r->permission_id}")->all();
        sort($expected);
        sort($found);
        $this->assertSame($expected, $found, 'the backup holds exactly the removed links');
        $this->assertGreaterThanOrEqual(13, $kept, '12 role links (4 roles x 3) and the account link are written to the backup first');
        $this->assertSame(1, DB::table(self::BACKUP)->where('holder', 'account')->where('holder_id', $countryAccount)->count());
        $this->assertSame(3, DB::table(self::BACKUP)->where('holder', 'role')->where('holder_id', $subRegion)->count());

        $this->migration()->up();   // a second run
        $this->assertSame($before + $kept, DB::table(self::BACKUP)->count(), 'a second run finds nothing to remove and writes nothing');
    }
}
