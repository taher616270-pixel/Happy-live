<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\FeatureRegistrations;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\TestCase;

/**
 * Meow upgrade rehearsal 2026-11-13: after PermissionTypeSeeder 245 permissions that a role holds had no permission_types row (2 before), 15
 * (category, type) tabs of the role screen were gone, and the role categories Milestone and reward had types but no tab. The seeder truncates
 * permission_types and role_categories and names again only what the base and the REGISTERED features declare; a server that ran as one application
 * holds grants of features this process has not registered. A permission somebody holds keeps its types and its tab; a retired one is not brought back.
 */
final class PermissionTypeSeederKeepsTheTypesOfAGrantedPermissionTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    private array $gates = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
        $this->gates = (new \ReflectionProperty(FeatureRegistrations::class, 'writeGates'))->getValue();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureRegistrations::class, 'writeGates'))->setValue(null, $this->gates);
        parent::tearDown();
    }

    private function permission(string $slug, string $category, string $type = 'admin', bool $granted = true): int
    {
        $id = (int) DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'category' => $category, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_types')->insert(['permission_id' => $id, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('role_categories')->updateOrInsert(['slug' => $category, 'type' => $type], ['name_en' => $category, 'sort' => 900, 'created_at' => now(), 'updated_at' => now()]);
        if ($granted) {
            DB::table('admin_role_permissions')->insert(['role_id' => (int) DB::table('admin_roles')->min('id'), 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    /** granted permissions with no type at all (the rehearsal's Q2) */
    private function untypedGranted(): int
    {
        return DB::table('admin_permissions as p')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('admin_role_permissions as rp')->whereColumn('rp.permission_id', 'p.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('permission_types as t')->whereColumn('t.permission_id', 'p.id'))
            ->count();
    }

    public function test_a_permission_a_role_holds_keeps_its_type_and_its_tab_when_no_feature_declares_it(): void
    {
        $id = $this->permission('browse-zz-orphan', 'ZZ Orphan');
        (new PermissionTypeSeeder())->run();
        $before = $this->untypedGranted();

        (new PermissionTypeSeeder())->run();

        $this->assertSame(['admin'], DB::table('permission_types')->where('permission_id', $id)->pluck('type')->all());
        $this->assertTrue(DB::table('role_categories')->where(['slug' => 'ZZ Orphan', 'type' => 'admin'])->exists(), 'the tab of its category is back');
        $this->assertSame($before, $this->untypedGranted(), 'Q2 does not grow');
    }

    public function test_a_granted_permission_the_rebuild_already_typed_gets_nothing_more(): void
    {
        // the rebuild gave it a type of its own (country); the admin type the old rows held for it is not put back beside it
        $id = $this->permission('browse-zz-typed', 'ZZ Typed', 'country');
        $was = [
            'types' => [['id' => 1, 'permission_id' => $id, 'type' => 'admin', 'created_at' => now(), 'updated_at' => now()]],
            'categories' => [['id' => 1, 'slug' => 'ZZ Typed', 'type' => 'admin', 'name_en' => 'ZZ Typed', 'sort' => 900, 'created_at' => now(), 'updated_at' => now()]],
        ];
        DB::table('role_categories')->where(['slug' => 'ZZ Typed', 'type' => 'admin'])->delete();

        $give = new \ReflectionMethod(PermissionTypeSeeder::class, 'giveBackGrantedTypes');
        $give->invoke(new PermissionTypeSeeder(), $was);

        $this->assertSame(['country'], DB::table('permission_types')->where('permission_id', $id)->pluck('type')->all());
        $this->assertFalse(DB::table('role_categories')->where(['slug' => 'ZZ Typed', 'type' => 'admin'])->exists());
    }

    public function test_a_granted_permission_that_held_admin_and_country_has_both_after_the_seeder(): void
    {
        // meow7: the live country/region rows went back first, so browse-Bds-like gates looked "typed" and lost their admin type
        $id = $this->permission('browse-zz-two', 'ZZ Two', 'admin');
        DB::table('permission_types')->insert(['permission_id' => $id, 'type' => 'country', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('role_categories')->updateOrInsert(['slug' => 'ZZ Two', 'type' => 'country'], ['name_en' => 'ZZ Two', 'sort' => 900, 'created_at' => now(), 'updated_at' => now()]);

        (new PermissionTypeSeeder())->run();

        $this->assertEqualsCanonicalizing(['admin', 'country'], DB::table('permission_types')->where('permission_id', $id)->pluck('type')->all());
        $this->assertTrue(DB::table('role_categories')->where(['slug' => 'ZZ Two', 'type' => 'admin'])->exists(), 'its admin tab is back');
    }

    public function test_a_permission_nobody_holds_is_not_given_a_type_nobody_declares(): void
    {
        $id = $this->permission('browse-zz-nobody', 'ZZ Nobody', 'admin', false);

        (new PermissionTypeSeeder())->run();

        $this->assertSame(0, DB::table('permission_types')->where('permission_id', $id)->count());
    }

    public function test_a_retired_permission_that_is_still_granted_is_removed_and_not_brought_back(): void
    {
        $id = $this->permission('browse-config', 'Work Settings');

        (new PermissionTypeSeeder())->run();

        $this->assertFalse(DB::table('admin_permissions')->where('id', $id)->exists());
        $this->assertSame(0, DB::table('permission_types')->where('permission_id', $id)->count());
    }

    public function test_the_category_of_a_gate_a_feature_registers_gets_its_tab(): void
    {
        FeatureRegistrations::writeGate('zz_owner', 'zz-gate-page', ['ZZ Gate Tab', ['create', 'edit'], ['admin']]);
        DB::table('role_categories')->where('slug', 'ZZ Gate Tab')->delete();

        (new PermissionTypeSeeder())->run();

        $this->assertTrue(DB::table('role_categories')->where(['slug' => 'ZZ Gate Tab', 'type' => 'admin'])->exists(), 'the gate has a tab on the role screen');
        $id = (int) DB::table('admin_permissions')->where('slug', 'create-zz-gate-page')->value('id');
        $this->assertSame(['admin'], DB::table('permission_types')->where('permission_id', $id)->pluck('type')->all());
    }

    public function test_an_existing_tab_of_a_gate_category_keeps_its_place(): void
    {
        FeatureRegistrations::writeGate('zz_owner', 'zz-gate-page', ['ZZ Gate Tab', ['create'], ['admin']]);
        DB::table('role_categories')->updateOrInsert(['slug' => 'ZZ Gate Tab', 'type' => 'admin'], ['name_en' => 'ZZ Gate Tab', 'sort' => 4242, 'created_at' => now(), 'updated_at' => now()]);

        \Database\Seeders\ResourceWriteGateSeeder::plant();

        $this->assertSame(4242, (int) DB::table('role_categories')->where(['slug' => 'ZZ Gate Tab', 'type' => 'admin'])->value('sort'));
        $this->assertSame(1, DB::table('role_categories')->where(['slug' => 'ZZ Gate Tab', 'type' => 'admin'])->count());
    }
}
