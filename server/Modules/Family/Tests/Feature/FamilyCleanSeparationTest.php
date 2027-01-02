<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Tests\Support\BaseFactoryColumns;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Repositories\FamilyRepository;
use Modules\Family\Repositories\FamilyUserRepository;
use Tests\Concerns\ProvisionsAdminRbac;
use Encore\Admin\Facades\Admin as AdminFacade;
use Tests\TestCase;

/**
 * The families run with the other features closed, leave no trace of them, and carry no column or class nobody uses.
 * - the agencies' `targets` / `liveTime` relations and the special-id relation are absent: the family pages and lists
 *   still answer, and the "targets" tab and column do not appear;
 * - the gifts' supporters call is absent: the target rows show no supporters and nothing breaks;
 * - the four tables have exactly the live columns.
 */
class FamilyCleanSeparationTest extends TestCase
{
    use BaseFactoryColumns;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** @var array<string,mixed> the resolvers taken away by a test, put back in tearDown */
    private array $taken = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
    }

    protected function tearDown(): void
    {
        if ($this->taken !== []) {
            $prop = new \ReflectionProperty(Model::class, 'relationResolvers');
            $all = $prop->getValue();
            foreach ($this->taken as $name => $resolver) {
                if ($resolver === null) {
                    unset($all[User::class][$name]);
                } else {
                    $all[User::class][$name] = $resolver;
                }
            }
            $prop->setValue(null, $all);
        }
        parent::tearDown();
    }

    /** The feature that owns the relation is "not installed": Eloquent does not know it on User. */
    private function withoutUserRelations(string ...$names): void
    {
        $prop = new \ReflectionProperty(Model::class, 'relationResolvers');
        $all = $prop->getValue();
        foreach ($names as $name) {
            if (! isset($all[User::class][$name])) {
                continue;
            }
            $this->taken[$name] = $all[User::class][$name];
            unset($all[User::class][$name]);
        }
        $prop->setValue(null, $all);
        $this->assertFalse((new User)->isRelation($names[0]), 'precondition: the relation is really gone');
    }

    private function user(string $tag): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'QA-sep-' . $tag, 'uid' => (string) random_int(10000000, 99999999),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    /** @return array{0:Family,1:User,2:User} */
    private function family(): array
    {
        $owner = $this->user('owner');
        $member = $this->user('member');
        $family = Family::query()->create([
            'name' => 'sep-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $owner->id,
            'num' => 20, 'image' => '', 'status' => 1,
        ]);
        foreach ([[$owner, 2], [$member, 0]] as [$u, $type]) {
            FamilyUser::query()->create(['user_id' => $u->id, 'family_id' => $family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $u->id)->update(['family_id' => $family->id]);
        }

        return [$family, $owner, $member];
    }

    /** The platform administrator role holds the '*' grant: a narrower grant that misses one gate makes the page answer "Permission denied" and exit() the whole run. */
    private function adminUser(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'family-sep-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Family sep',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['user_id' => $adminId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        Admin::flushAllCachedPermissions();
        Cache::flush();

        return Admin::findOrFail($adminId);
    }

    public function test_the_dead_columns_are_gone_and_every_live_one_is_still_there(): void
    {
        $dead = [
            'families' => ['is_success', 'speakswitch', 'update_user_id', 'suctime', 'start_time', 'hot', 'today_rank', 'week_rank', 'month_rank'],
            'family_user' => ['type', 'ope_user_id', 'ope_time', 'closeswitch'],
            'family_levels' => ['type', 'sort', 'name_en'],
        ];
        foreach ($dead as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column} is dead and must be dropped");
            }
        }

        $live = [
            'families' => ['id', 'image', 'name', 'introduce', 'notice', 'num', 'user_id', 'status', 'current_level_id', 'total_diamond', 'country_id', 'created_at', 'updated_at'],
            'family_user' => ['id', 'user_id', 'family_id', 'user_type', 'status', 'created_at', 'updated_at'],
            'family_levels' => ['id', 'name', 'img', 'exp', 'members', 'admins', 'created_at', 'updated_at'],
            'family_ranks' => ['id', 'family_id', 'day', 'month', 'year', 'coins', 'created_at', 'updated_at'],
        ];
        foreach ($live as $table => $columns) {
            $this->assertTrue(Schema::hasColumns($table, $columns), "{$table} lost a live column");
        }
    }

    public function test_the_dead_columns_migration_copies_values_only_for_a_table_that_has_rows(): void
    {
        $migration = require base_path('Modules/Family/Database/Migrations/2026_10_21_090000_drop_the_dead_family_columns.php');
        $none = 'no_such_backup_' . uniqid();

        DB::table('family_levels')->delete();
        $this->assertFalse($migration->needsBackup('family_levels', $none), 'a fresh install has no values to keep: no backup table');

        DB::table('family_levels')->insert(['name' => 'kept', 'exp' => 1, 'members' => 1, 'admins' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue($migration->needsBackup('family_levels', $none), 'a server that has rows keeps its values');
        $this->assertFalse($migration->needsBackup('family_levels', 'family_levels'), 'a backup that already exists is not made again');
    }

    public function test_the_member_lists_load_without_the_special_id_relation(): void
    {
        [$family, $owner, $member] = $this->family();
        $this->withoutUserRelations('specialId');

        $found = app(FamilyRepository::class)->findById($family->id);
        $this->assertSame($family->id, $found->id);
        $this->assertSame($owner->id, $found->owner->id);
        $this->assertCount(1, $found->allMembers, 'the accepted non-owner member');

        FamilyUser::query()->create(['user_id' => $this->user('asker')->id, 'family_id' => $family->id, 'user_type' => 0, 'status' => 0]);
        $requests = app(FamilyUserRepository::class)->requestUsersList($owner->id, $family->id);
        $this->assertCount(1, $requests);
        $this->assertNotNull($requests->first()->user);
    }

    public function test_the_family_profile_page_answers_without_the_agencies_targets_and_without_the_gifts(): void
    {
        [$family] = $this->family();
        $this->withoutUserRelations('targets');
        $this->adminUser();

        $html = $this->get('/admin/families/' . $family->id)->getContent();

        $this->assertStringContainsString($family->name, $html, 'the page itself answers');
        $this->assertStringNotContainsString('targets-tab', $html, 'no targets tab without the agencies feature');
        $this->assertStringNotContainsString('?tab=targets', $html);
    }

    public function test_the_family_profile_page_keeps_the_targets_tab_when_the_agencies_gave_the_relation(): void
    {
        // the agencies are not installed here: stand in for the relation they give the users, over a temporary table (it commits nothing)
        $this->withoutUserRelations('targets');
        Schema::create('family_targets_probe', function ($table) {
            $table->temporary();
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('add_month');
            $table->unsignedSmallInteger('add_year');
        });
        User::resolveRelationUsing('targets', fn (User $user) => $user->hasMany(FamilyTargetsProbe::class, 'user_id'));
        $this->taken['targets'] ??= null;
        [$family] = $this->family();
        $this->adminUser();

        try {
            $html = $this->get('/admin/families/' . $family->id)->getContent();
        } finally {
            Schema::dropIfExists('family_targets_probe');
        }

        $this->assertStringContainsString('tab=targets', $html);
    }

    public function test_the_users_family_screen_answers_without_the_agencies_relations(): void
    {
        $this->family();
        $this->withoutUserRelations('targets', 'liveTime');
        $this->adminUser();

        $response = $this->get('/admin/family-users');

        $response->assertOk();
        $this->assertStringNotContainsString('grid-expand', $response->getContent(), 'the target column is the only expandable one and it needs the agencies relation');
    }

    public function test_the_users_family_screen_filters_by_family_and_the_join_does_not_make_the_column_ambiguous(): void
    {
        [$family, , $member] = $this->family();
        $this->adminUser();

        $this->get('/admin/family-users?family_id=' . $family->id)->assertOk()->assertSee($member->name);
        $this->get('/admin/family-users?family_id=' . ($family->id + 100000))->assertOk()->assertDontSee($member->name);
    }

    public function test_the_member_buttons_of_the_family_page_are_confirmed_forms_without_a_script_of_their_own(): void
    {
        [$family, , $member] = $this->family();
        $this->adminUser();

        $html = $this->get('/admin/families/' . $family->id)->assertOk()->getContent();
        $row = FamilyUser::query()->where('user_id', $member->id)->firstOrFail();

        $this->assertStringContainsString('action="' . url('admin/families/kick/' . $row->id) . '"', $html);
        $this->assertStringContainsString('action="' . url('admin/families/toggle-admin/' . $row->id) . '"', $html);
        $this->assertStringContainsString('data-confirm=', $html);
        $this->assertStringNotContainsString('Swal.fire', $html);
        $this->assertStringNotContainsString('btn-kick', $html);
    }

    public function test_kicking_a_member_from_the_panel_form_removes_the_row_and_goes_back_and_the_owner_stays(): void
    {
        [, $owner, $member] = $this->family();
        $this->adminUser();
        $memberRow = FamilyUser::query()->where('user_id', $member->id)->firstOrFail();
        $ownerRow = FamilyUser::query()->where('user_id', $owner->id)->firstOrFail();

        $this->post('/admin/families/kick/' . $ownerRow->id)->assertForbidden();
        $this->assertSame(1, FamilyUser::query()->whereKey($ownerRow->id)->count());

        $this->post('/admin/families/kick/' . $memberRow->id)->assertRedirect();
        $this->assertSame(0, FamilyUser::query()->whereKey($memberRow->id)->count());
        $this->assertEmpty(DB::table('users')->where('id', $member->id)->value('family_id'));
    }

    public function test_the_family_pages_and_the_family_users_page_answer_and_there_is_no_export(): void
    {
        [$family, , $member] = $this->family();
        $this->adminUser();

        $this->get('/admin/families')->assertOk()->assertSee($family->name);
        $this->get('/admin/family-users/' . $member->id)->assertOk()->assertSee($family->name);
        $this->get('/admin/family-users/' . $this->user('stranger')->id)->assertNotFound();
        $this->get('/admin/families-excel')->assertNotFound();
    }
}

class FamilyTargetsProbe extends Model
{
    protected $table = 'family_targets_probe';
    public $timestamps = false;
}
