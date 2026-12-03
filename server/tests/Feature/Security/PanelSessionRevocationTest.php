<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\Code;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The part that works with any session driver. Deleting rows from the `sessions` table revokes nothing on redis: a session is now bound to the password it was opened under (PanelSessionBinding, checked by AuthenticateWeb
 * on every panel request), so a password change or a recovery ends every OTHER session of the account, and the session that
 * made the change stays.
 *
 * Run on the array driver (phpunit.xml): it has no `sessions` table at all, so the table wipe cannot be what these pass on.
 * Two "devices" are two session payloads of the same account, taken at login and replayed with withSession().
 */
class PanelSessionRevocationTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PASSWORD = 'old-password-9';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->assertSame('array', config('session.driver'), 'this test is about a non-database session driver');
        Cache::flush();
        Bus::fake();
        \App\Models\Admin::flushAllCachedPermissions();
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> gate, account type, login url, a page that needs the session */
    public static function gates(): array
    {
        return [
            'admin' => ['admin', 'employee', '/admin/login', '/admin/auth/setting'],
        ];
    }

    private function account(string $type, array $more = []): Admin
    {
        $id = DB::table('admin_users')->insertGetId($more + [
            'email' => $u = 'q327s-' . $type . '-' . uniqid(), 'email' => $u, 'password' => Hash::make(self::PASSWORD), 'name' => 'Q327S', 'type' => $type,
            'phone_code' => '+20', 'phone' => '10' . random_int(10000000, 99999999), 
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($type === 'employee') {
            DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            Admin::flushAllCachedPermissions();
        }

        return Admin::findOrFail($id);
    }

    /** a fresh device: log in through the gate and keep the session it was given */
    private function device(string $loginUrl, Admin $a): array
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post($loginUrl, ['email' => $a->email, 'email' => $a->email, 'password' => self::PASSWORD]);

        return session()->all();
    }

    /** replay a device's session; the answer to GET $url */
    private function openAs(array $session, string $url)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->withSession($session)->get($url);
    }

    private function isSignedIn($response): bool
    {
        return $response->getStatusCode() === 200;
    }

    /** the settings PUT of each gate, as the account would send it */
    private function changePasswordFrom(array $session, string $gate, string $new): array
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $url = match ($gate) {
            'admin' => '/admin/auth/setting',
        };
        $this->withSession($session)->put($url, [
            'name' => 'Q327S', 'password' => $new, 'password_confirmation' => $new, 'current_password' => self::PASSWORD,
        ]);

        return session()->all();
    }

    // ------------------------------------------------------------------ the settings form

    /** @dataProvider gates */
    public function test_a_password_change_ends_the_other_device_and_keeps_the_one_that_made_it(string $gate, string $type, string $loginUrl, string $page): void
    {
        $a = $this->account($type);
        $phone = $this->device($loginUrl, $a);
        $laptop = $this->device($loginUrl, $a);

        $this->assertTrue($this->isSignedIn($this->openAs($phone, $page)), 'the device is not signed in before the change: the test proves nothing');
        $this->assertTrue($this->isSignedIn($this->openAs($laptop, $page)));

        $afterChange = $this->changePasswordFrom($laptop, $gate, 'brand-new-pass-1');
        $this->assertTrue(Hash::check('brand-new-pass-1', DB::table('admin_users')->where('id', $a->id)->value('password')), 'the password did not change: the test proves nothing');

        $this->assertFalse($this->isSignedIn($this->openAs($phone, $page)), 'the other device is still signed in after the password changed');
        $this->assertTrue($this->isSignedIn($this->openAs($afterChange, $page)), 'the device that changed the password was thrown out');
    }
}
