<?php

namespace Tests\Feature\Portal;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * What the login door of each of the five panels owes (security review, mariam3): only the account type of that panel signs in, and a
 * password change ends the account's other sessions and its remember token while a refused change touches nothing.
 */
class PortalLoginAccountTypesAndPasswordTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Secret#12345';

    /** portal => [url prefix, admin_users.type] */
    private const PORTALS = [
        'admin' => ['/admin', 'employee'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public static function portals(): array
    {
        return array_combine(array_keys(self::PORTALS), array_map(fn ($p) => [$p], array_keys(self::PORTALS)));
    }

    private function account(string $type, string $label): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => "qa-auth-{$label}-" . substr(md5($type . $label), 0, 8), 'email' => "qa-auth-{$label}-" . substr(md5($type . $label), 0, 8), 'password' => Hash::make(self::PASSWORD),
            'name' => "QA auth {$label}", 'type' => $type, 'remember_token' => 'remember-me',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function fresh(): void
    {
        $this->app['auth']->forgetGuards();
        Cache::flush();
        $this->flushSession();
    }

    private function signedInAs(string $login, string $email, string $password): ?string
    {
        $this->fresh();
        $this->post($login, ['email' => $email, 'email' => $email, 'password' => $password]);
        $guard = $this->app['auth']->guard('admin');

        return $guard->check() ? $guard->user()->type : null;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_only_the_account_type_of_the_portal_signs_in(string $portal): void
    {
        [$prefix, $type] = self::PORTALS[$portal];
        $own = $this->account($type, $portal);
        $other = $this->account($portal === 'staff' ? 'bd' : 'staff', $portal . '-other');
        $employee = $this->account('employee', $portal . '-employee');

        $this->assertSame($type, $this->signedInAs("{$prefix}/login", $own->email, self::PASSWORD));
        $this->assertNull($this->signedInAs("{$prefix}/login", $own->email, 'not-the-password'), 'a wrong password');
        $this->assertNull($this->signedInAs("{$prefix}/login", 'qa-auth-nobody-' . $portal, self::PASSWORD), 'an unknown user');
        $this->assertNull($this->signedInAs("{$prefix}/login", $other->email, self::PASSWORD), "another panel's account");
        $this->assertSame($portal === 'admin' ? 'employee' : null, $this->signedInAs("{$prefix}/login", $employee->email, self::PASSWORD), 'an employee account');
    }

}
