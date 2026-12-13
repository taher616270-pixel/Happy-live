<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The "frozen" switch on the admin agencies grid posts one column:
 * { is_frozen: 1, _method: PUT, _edit_inline: true }
 * (laravel-admin grid/inline-edit/switch.blade.php). It still ran the whole
 * form's saving/saved hooks, written for the full edit form:
 *
 *  - `!request('bd_id') && $isEditing` read the missing bd_id as "cleared" and
 *    moved the agency to the default BD;
 *  - the owner bookkeeping set the owner's users.agency_id/is_host/type_user
 *    and opened an ownership join row again, pulling back an owner who had
 *    left the agency.
 *
 * Freezing an agency must freeze it and nothing else.
 */
class AgencyInlineSwitchDoesNotMoveBdOrOwnerTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('admin_users')->where('type', 'bd')->where('default', 1)->update(['default' => 0]);
    }

    private function insertAdmin(array $attrs): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'nour-i-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'nour',
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function fixture(): array
    {
        $adminId = $this->insertAdmin(['type' => 'admin']);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));

        $defaultBd = $this->insertAdmin(['type' => 'bd', 'country_id' => 0, 'default' => 1]);
        $bd = $this->insertAdmin(['type' => 'bd']);

        // An owner who has since left the agency: still app_owner_id, but no
        // longer a member (agency_id 0, not a host).
        $owner = DB::table('users')->insertGetId([
            'name' => 'nour-o-' . uniqid(), 'uid' => random_int(100000, 999999),
            'agency_id' => 0, 'is_host' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'nour-freeze-' . uniqid(), 'type' => 1, 'app_owner_id' => $owner,
            'bd_id' => $bd, 'coins' => 0, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('defaultBd', 'bd', 'owner', 'agencyId');
    }

    private function toggle(int $agencyId, int $value)
    {
        $request = \Illuminate\Http\Request::create('/admin/agencies/' . $agencyId, 'PUT', [
            'is_frozen' => $value, '_edit_inline' => 'true',
        ]);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            return app(AdminAgencyController::class)->update($agencyId);
        } catch (\Throwable $e) {
            return $e;
        }
    }

    public function test_the_frozen_switch_does_not_move_the_agency_to_the_default_bd(): void
    {
        $f = $this->fixture();

        $response = $this->toggle($f['agencyId'], 1);

        $this->assertNotInstanceOf(\Throwable::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $this->assertSame(1, (int) DB::table('agencies')->where('id', $f['agencyId'])->value('is_frozen'), 'the switch must still freeze');
        $this->assertSame($f['bd'], (int) DB::table('agencies')->where('id', $f['agencyId'])->value('bd_id'), 'freezing must not move the agency to the default BD');
    }

    public function test_the_frozen_switch_does_not_pull_a_departed_owner_back_in(): void
    {
        $f = $this->fixture();

        $this->toggle($f['agencyId'], 1);

        $owner = DB::table('users')->where('id', $f['owner'])->first(['agency_id', 'is_host']);
        $this->assertSame(0, (int) $owner->agency_id, 'freezing must not re-attach the owner');
        $this->assertSame(0, (int) $owner->is_host);
        $this->assertFalse(
            DB::table('users_joined_agencies')->where('user_id', $f['owner'])->where('agency_id', $f['agencyId'])->exists(),
            'freezing must not open an ownership join row'
        );
        $this->assertSame($f['owner'], (int) DB::table('agencies')->where('id', $f['agencyId'])->value('app_owner_id'));
    }

    private function inline(int $agencyId, array $data)
    {
        $request = \Illuminate\Http\Request::create('/admin/agencies/' . $agencyId, 'PUT', $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            return app(AdminAgencyController::class)->update($agencyId);
        } catch (\Throwable $e) {
            return $e;
        }
    }

    private function assertAgencyUnchanged(array $f, string $why): void
    {
        $row = DB::table('agencies')->where('id', $f['agencyId'])->first(['app_owner_id', 'bd_id', 'is_frozen']);
        $this->assertSame($f['owner'], (int) $row->app_owner_id, $why . ': owner');
        $this->assertSame($f['bd'], (int) $row->bd_id, $why . ': bd');
    }

    /**
     * #100 review. _edit_inline is sent by the client. Skipping the ownership
     * logic on it, while the form still writes every posted field and update()
     * suppresses AgencyObserver's transfer, let one PUT change the owner and
     * the BD with no ownership bookkeeping at all.
     */
    public function test_an_inline_edit_cannot_carry_the_owner_or_the_bd(): void
    {
        $f = $this->fixture();
        $intruder = DB::table('users')->insertGetId([
            'name' => 'nour-x-' . uniqid(), 'uid' => random_int(100000, 999999), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->inline($f['agencyId'], [
            '_edit_inline' => 'true', 'is_frozen' => 1,
            'app_owner_id' => (string) $intruder, 'bd_id' => (string) $f['defaultBd'],
        ]);

        $this->assertNotInstanceOf(\Throwable::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $this->assertSame(422, $response->getStatusCode(), 'an inline edit carrying other columns must be refused');
        $this->assertAgencyUnchanged($f, 'inline edit with extra columns');
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $f['agencyId'])->value('is_frozen'), 'a refused request writes nothing');
    }

    /** The x-editable shape: { _editable, name, value, pk }. */
    public function test_an_editable_request_naming_another_column_is_refused(): void
    {
        $f = $this->fixture();

        $response = $this->inline($f['agencyId'], [
            '_editable' => '1', 'pk' => $f['agencyId'], 'name' => 'bd_id', 'value' => (string) $f['defaultBd'],
        ]);

        $this->assertNotInstanceOf(\Throwable::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $this->assertSame(422, $response->getStatusCode());
        $this->assertAgencyUnchanged($f, 'editable naming bd_id');
    }

    /** Reverse risk: unfreezing works too. */
    public function test_the_switch_unfreezes(): void
    {
        $f = $this->fixture();
        DB::table('agencies')->where('id', $f['agencyId'])->update(['is_frozen' => 1]);

        $this->toggle($f['agencyId'], 0);

        $this->assertSame(0, (int) DB::table('agencies')->where('id', $f['agencyId'])->value('is_frozen'));
        $this->assertSame($f['bd'], (int) DB::table('agencies')->where('id', $f['agencyId'])->value('bd_id'));
    }
}
