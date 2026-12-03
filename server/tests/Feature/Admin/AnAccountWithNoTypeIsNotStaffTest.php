<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\AuthenticateWeb;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The sign-in gate admits type 'employee' only. No other gate may read an account with no type as staff either. */
class AnAccountWithNoTypeIsNotStaffTest extends TestCase
{
    use DatabaseTransactions;

    private function account(?string $type): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-nt-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA no type', 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_ofType_employee_does_not_return_an_account_with_no_type(): void
    {
        $staff = $this->account('employee');
        $blank = $this->account(null);

        $this->assertSame([$staff], AdminUser::ofType('employee')->whereIn('id', [$staff, $blank])->pluck('id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_no_panel_owns_an_account_with_no_type(): void
    {
        $this->assertTrue(AuthenticateWeb::panelOwnsType('admin', 'employee'));
        $this->assertFalse(AuthenticateWeb::panelOwnsType('admin', null));
        $this->assertNull(AuthenticateWeb::portalKeyOwning(null));
    }
}
