<?php

namespace Tests\Feature\Security;

use App\Admin\Fields\Password;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * /admin/auth/setting changes the sign-in e-mail and the password, so a stolen session alone must not (the portals' forms already ask
 * for the current password, with the 5-wrong-values lock); a changed e-mail ends the other sessions like a changed password does.
 * /admin/login answers a soft-deleted account like an unknown one and spends one hash comparison either way.
 */
class PanelAdminSettingsAndLoginHardeningTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PASSWORD = 'correct-horse-9';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Admin::flushAllCachedPermissions();
    }

    private function employee(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'hard-' . uniqid() . '@example.test', 'password' => Hash::make(self::PASSWORD), 'name' => 'Hard', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function device(Admin $a): array
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post('/admin/login', ['email' => $a->email, 'password' => self::PASSWORD]);

        return session()->all();
    }

    private function save(array $session, array $body)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->withSession($session)->put('/admin/auth/setting', $body + ['name' => 'Hard', 'password' => Password::PLACEHOLDER, 'password_confirmation' => Password::PLACEHOLDER]);
    }

    private function stillSignedIn(array $session): bool
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->withSession($session)->get('/admin/auth/setting')->getStatusCode() === 200;
    }

    public function test_the_email_is_not_changed_without_the_current_password(): void
    {
        $a = $this->employee();
        $session = $this->device($a);

        $this->save($session, ['email' => 'taken-over@example.test']);
        $this->save($session, ['email' => 'taken-over@example.test', 'current_password' => 'not-the-password']);
        $this->save($session, ['email' => 'taken-over@example.test', 'current_password' => ['x']]);

        $this->assertSame($a->email, DB::table('admin_users')->where('id', $a->id)->value('email'));
    }

    public function test_the_password_is_not_changed_without_the_current_password(): void
    {
        $a = $this->employee();
        $hash = $a->password;
        $session = $this->device($a);

        $this->save($session, ['password' => 'a-brand-new-one-1', 'password_confirmation' => 'a-brand-new-one-1']);

        $this->assertSame($hash, DB::table('admin_users')->where('id', $a->id)->value('password'));
    }

    public function test_many_wrong_values_lock_the_form_even_for_the_right_password(): void
    {
        $a = $this->employee();
        $session = $this->device($a);

        for ($i = 0; $i < 26; $i++) {
            $this->save($session, ['email' => 'taken-over@example.test', 'current_password' => 'guess-' . $i]);
        }
        $this->save($session, ['email' => 'taken-over@example.test', 'current_password' => self::PASSWORD]);

        $this->assertSame($a->email, DB::table('admin_users')->where('id', $a->id)->value('email'));
    }

    public function test_the_right_password_changes_the_email_and_ends_the_other_device_but_not_this_one(): void
    {
        $a = $this->employee();
        $mine = $this->device($a);
        $other = $this->device($a);
        $this->assertTrue($this->stillSignedIn($other));

        $this->save($mine, ['email' => 'Moved-' . uniqid() . '@Example.test', 'current_password' => self::PASSWORD]);
        $afterSave = session()->all();

        $this->assertStringStartsWith('moved-', (string) DB::table('admin_users')->where('id', $a->id)->value('email'));
        $this->assertFalse($this->stillSignedIn($other), 'the other device must be signed out when the e-mail changes');
        $this->assertTrue($this->stillSignedIn($afterSave), 'the device that changed it stays in');
    }

    public function test_a_soft_deleted_account_gets_the_failure_message_not_an_error(): void
    {
        $a = $this->employee();
        $this->post('/admin/login', ['email' => 'nobody-' . uniqid() . '@example.test', 'password' => self::PASSWORD]);
        $expected = session('errors')->get('email');

        DB::table('admin_users')->where('id', $a->id)->update(['deleted_at' => now()]);
        $this->flushSession();
        $response = $this->post('/admin/login', ['email' => $a->email, 'password' => self::PASSWORD]);

        $response->assertSessionHasErrors('email');
        $this->assertSame($expected, session('errors')->get('email'));
        $this->assertNull(Auth::guard('admin')->id());
    }

    public function test_an_unknown_address_still_costs_one_hash_comparison(): void
    {
        Hash::partialMock()->shouldReceive('check')->atLeast()->once()->andReturn(false);

        $this->post('/admin/login', ['email' => 'nobody-' . uniqid() . '@example.test', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
    }
}
