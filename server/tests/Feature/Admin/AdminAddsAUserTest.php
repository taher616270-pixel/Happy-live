<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The users list lets an administrator add an app user by email and password (and a name): the base's fields only, under a sign-up's rules. */
class AdminAddsAUserTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function signIn(bool $platformAdmin = true): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-add-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        if ($platformAdmin) {
            DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
            $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $this->adminRoleId('administrator'), 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
    }

    private function add(array $body)
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/add-user', $body);
    }

    public function test_an_administrator_without_the_create_permission_adds_nobody(): void
    {
        $this->signIn(false);
        $email = 'qa.nope.' . uniqid() . '@example.test';

        $response = $this->add(['email' => $email, 'password' => 'Correct-Horse-1']);

        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertSame(0, User::where('email', $email)->count());
    }

}
