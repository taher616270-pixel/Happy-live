<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The P2 half of Youssef's N9 review (10-11): a panel account holding one unrelated grant (edit-rooms) reached every
 * profile action below and changed the user. Each now needs the users screen's own grant for it - the slug the
 * profile page already shows the button by (PermissionTypeSeeder 'users' additional) - or the platform admin;
 * pack/free gives value away: platform administrators only. (The rooms and agency actions of that review are tested by their own features.)
 */
class UserProfileActionsGateTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Mall'];

    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-hamza-p2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA hamza p2',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-hamza-p2-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'QA-hamza-p2', 'uid' => (string) random_int(10000000, 99999999),
            'can_play' => 2, 'earnings_transfer_enabled' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the store's own profile actions: route => the grant it needs; '*' = platform administrators only (the other features' actions on the users screen are tested by their owners) */
    public static function actions(): array
    {
        return [
            'delete-pack' => ['/admin/delete-pack/999999999', 'edit-users', []],
            'pack-free' => ['/admin/pack/free', '*', []],
        ];
    }

    private function hit(Admin $actor, string $uri, array $body, int $userId)
    {
        $uri = str_replace('{u}', (string) $userId, $uri);
        $body = array_map(fn ($v) => $v === '{u}' ? $userId : $v, $body);

        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post($uri, $body);
    }

    /** @dataProvider actions */
    public function test_an_unrelated_grant_is_refused_and_changes_nothing(string $uri, string $grant, array $body): void
    {
        $userId = $this->user();
        $before = DB::table('users')->where('id', $userId)->first(['can_play', 'earnings_transfer_enabled']);

        $this->hit($this->employeeWith(['edit-rooms']), $uri, $body, $userId)->assertStatus(403);

        $this->assertEquals($before, DB::table('users')->where('id', $userId)->first(['can_play', 'earnings_transfer_enabled']));
    }

    /** @dataProvider actions */
    public function test_the_screens_own_grant_gets_past_the_gate(string $uri, string $grant, array $body): void
    {
        $actor = $grant === '*' ? $this->employeeWith(['*']) : $this->employeeWith([$grant]);

        $this->assertNotSame(403, $this->hit($actor, $uri, $body, $this->user())->getStatusCode());
    }

    /** free pack days are value given away: the users screen's edit grant is not enough (owner via Salim, 10-11) */
    public function test_edit_users_cannot_give_free_pack_days(): void
    {
        $this->hit($this->employeeWith(['edit-users']), '/admin/pack/free', [], $this->user())->assertStatus(403);
    }
}
