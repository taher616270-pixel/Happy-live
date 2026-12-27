<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use Modules\AgencyApp\Support\AgencyBdAnswers;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 11-16: making an agency, the form asked for "the BD's ID" and he had no BD to look at. The BD box of the platform admin's agency
 * form is a pick list of the BDs that exist (searched by name, the BD's user ID or the BD number); a BD that does not exist is refused;
 * the box must be filled: no agency without a BD, and no default BD (owner 11-24).
 */
final class AgencyFormBdPickerTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! FeatureCalls::call('bd.installed', false)) {
            $this->markTestSkipped('the BD add-on is not installed on this server: the form has no BD box');
        }
        // no default BD unless a test makes one
        DB::table('admin_users')->where('type', 'bd')->where('default', 1)->update(['default' => 0]);
        Cache::forever('host_agency', 1);

        $this->adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'bdpick-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'bd pick admin', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $this->adminId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $name): array
    {
        $uid = (string) random_int(70000000, 79999999);
        $id = (int) DB::table('users')->insertGetId(['name' => $name, 'uid' => $uid, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $uid];
    }

    private function bd(string $name, ?int $appUserId = null, int $default = 0): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => null, 'password' => bcrypt('x'), 'name' => $name, 'type' => 'bd', 'app_id' => $appUserId === null ? null : (string) $appUserId,
            'default' => $default, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function store(array $data)
    {
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($this->adminId));
        $request = \Illuminate\Http\Request::create('/admin/agencies', 'POST', $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            return app(AdminAgencyController::class)->store();
        } catch (\Throwable $e) {
            return $e;
        }
    }

    private function payload(string $name, ?int $bdId): array
    {
        [$owner] = $this->user('bdpick-owner-' . uniqid());

        return ['bd_id' => $bdId === null ? '' : (string) $bdId, 'app_owner_id' => (string) $owner, 'name' => $name, 'status' => 1, 'phone' => '1012345678', 'phone_code' => '+20'];
    }

    public function test_the_box_is_a_list_of_the_bds_not_a_number_to_type(): void
    {
        $html = $this->actingAs(Admin::find($this->adminId), 'admin')->get('/admin/agencies/create')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select[^>]*name="bd_id"/', $html, 'the BD box is a select');
        $this->assertStringContainsString('users-bd2', $html, 'it searches the BDs as it is typed in');
        $this->assertStringContainsString(e(__('agency_form_bd')), $html);
        $this->assertStringContainsString(e(__('agency_form_bd_required')), $html, 'with no default BD it says a BD must be picked');
        $this->assertStringNotContainsString(e(__('bd id')), $html, 'no "BD ID" box');
    }

    public function test_a_bd_that_does_not_exist_is_refused_and_no_agency_is_made(): void
    {
        $missing = (int) DB::table('admin_users')->max('id') + 999;
        $name = 'bdpick-missing-' . uniqid();

        $response = $this->store($this->payload($name, $missing));

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $this->assertTrue($response->getSession()?->get('errors')?->has('bd_id') ?? false, 'the BD box carries the refusal');
        $this->assertFalse(DB::table('agencies')->where('name', $name)->exists());

        // an account of another kind is no BD either
        $country = (int) DB::table('admin_users')->insertGetId(['email' => 'bdpick-c-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'c', 'type' => 'country', 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->store($this->payload($name, $country));
        $this->assertTrue($response instanceof \Illuminate\Http\RedirectResponse && $response->getSession()?->get('errors')?->has('bd_id'));
        $this->assertFalse(DB::table('agencies')->where('name', $name)->exists());
    }

    public function test_the_bd_picked_from_the_list_is_the_agencys_bd(): void
    {
        $bd = $this->bd('bdpick-real-' . uniqid());
        $name = 'bdpick-ok-' . uniqid();

        $this->store($this->payload($name, $bd));

        $this->assertSame($bd, (int) DB::table('agencies')->where('name', $name)->value('bd_id'));
    }

    /** Owner 11-24: there is no default BD. A row still marked default (a client's old one) is not given to an agency left without one. */
    public function test_an_empty_box_is_refused_even_with_a_bd_still_marked_default(): void
    {
        $marked = $this->bd('bdpick-default-' . uniqid(), null, 1);
        $html = $this->actingAs(Admin::find($this->adminId), 'admin')->get('/admin/agencies/create')->assertOk()->getContent();
        $this->assertStringContainsString(e(__('agency_form_bd_required')), $html, 'the box says a BD must be picked');

        $name = 'bdpick-empty-' . uniqid();
        $response = $this->store($this->payload($name, null));

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $errors = $response->getSession()?->get('errors');
        $this->assertSame(__('agencyapp::dashboard.an_agency_needs_a_bd'), $errors?->first('bd_id'), 'the BD box says a BD is made first');
        $this->assertFalse(DB::table('agencies')->where('name', $name)->exists(), 'no agency without a BD');
        $this->assertSame(0, DB::table('agencies')->where('bd_id', $marked)->where('name', 'like', 'bdpick-%')->count(), 'nothing goes to the marked one');
    }

    /** Clearing the box on an agency that has a BD is the same refusal: the agency keeps its BD. */
    public function test_clearing_the_bd_of_an_agency_is_refused_and_it_keeps_its_bd(): void
    {
        $bd = $this->bd('bdpick-keep-' . uniqid());
        $this->bd('bdpick-default2-' . uniqid(), null, 1);
        $name = 'bdpick-clear-' . uniqid();
        $this->store($this->payload($name, $bd));
        $agencyId = (int) DB::table('agencies')->where('name', $name)->value('id');
        $this->assertGreaterThan(0, $agencyId);

        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($this->adminId));
        $request = \Illuminate\Http\Request::create('/admin/agencies/' . $agencyId, 'PUT', ['bd_id' => '', 'name' => $name, 'phone' => '1012345678', 'phone_code' => '+20']);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
        try {
            $response = app(AdminAgencyController::class)->update($agencyId);
        } catch (\Throwable $e) {
            $response = $e;
        }

        $this->assertFalse($response instanceof \Throwable, $response instanceof \Throwable ? $response->getMessage() : '');
        $this->assertSame($bd, (int) DB::table('agencies')->where('id', $agencyId)->value('bd_id'), 'the agency keeps its BD');
    }

    /**
     * A client's old agency with no BD is not saved without one either, when the request carries no BD box at all (the form's own rule
     * only sees a box that is posted): the save itself refuses, on the box.
     */
    public function test_an_old_agency_with_no_bd_is_not_saved_until_it_gets_one(): void
    {
        [$owner] = $this->user('bdpick-old-owner-' . uniqid());
        $name = 'bdpick-old-' . uniqid();
        $agencyId = (int) DB::table('agencies')->insertGetId(['name' => $name, 'app_owner_id' => $owner, 'bd_id' => null, 'type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($this->adminId));
        $request = \Illuminate\Http\Request::create('/admin/agencies/' . $agencyId, 'PUT', ['name' => $name . '-renamed', 'app_owner_id' => (string) $owner, 'phone' => '1012345678', 'phone_code' => '+20']);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
        try {
            $response = app(AdminAgencyController::class)->update($agencyId);
        } catch (\Throwable $e) {
            $response = $e;
        }

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $this->assertSame(__('agencyapp::dashboard.an_agency_needs_a_bd'), $response->getSession()?->get('errors')?->first('bd_id'));
        $this->assertSame($name, DB::table('agencies')->where('id', $agencyId)->value('name'), 'nothing was saved');
    }

    public function test_the_list_finds_a_bd_by_name_and_by_its_user_id_and_shows_that_id(): void
    {
        $tag = 'BDPICK' . random_int(100000, 999999);
        [$userId, $uid] = $this->user('bdpick-user');
        $bd = $this->bd($tag, $userId);
        $answers = app(AgencyBdAnswers::class);

        $byName = collect($answers->pickerPage($tag, null, 1, 10)->items());
        $this->assertSame([$bd], $byName->pluck('id')->map(fn ($id) => (int) $id)->all(), 'found by name');
        $this->assertSame($tag . ' - ID ' . $uid, $byName->first()->name, 'listed with the ID the app shows');

        $this->assertContains($bd, collect($answers->pickerPage($uid, null, 1, 50)->items())->pluck('id')->map(fn ($id) => (int) $id)->all(), 'found by the user ID');
        $this->assertGreaterThan(0, $answers->pickerPage('', null, 1, 10)->total(), 'an empty box lists the BDs');
        $this->assertSame([$bd => $tag . ' - ID ' . $uid], $answers->labels($bd), 'the chosen BD reads the same way');
    }

    /** Karam P2: "_" and "%" in the box are the characters typed: a name, a user ID or a BD number never matches through them */
    public function test_an_underscore_or_a_percent_in_the_box_matches_nothing_else(): void
    {
        $tag = (string) random_int(100000, 999999);
        [$userA] = $this->user('bdpick-wild-a');
        [$userB] = $this->user('bdpick-wild-b');
        $literal = $this->bd("BDW_{$tag}", $userA);
        $other = $this->bd("BDWX{$tag}", $userB);
        $answers = app(AgencyBdAnswers::class);
        $ids = fn (string $key) => collect($answers->pickerPage($key, null, 1, 100)->items())->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->assertSame([$literal], $ids("BDW_{$tag}"), 'the "_" of the name is an "_"');
        $this->assertNotContains($other, $ids("BDW_{$tag}"), 'an "_" is no wildcard for the name');
        $this->assertNotContains($other, $ids("%{$tag}"), 'a "%" is no wildcard for the name');
        $this->assertNotContains($other, $ids('%'), 'a lone "%" lists no BD by name, user ID or number');
        $this->assertNotContains($literal, $ids('%'));
        $this->assertNotContains($other, $ids('_'), 'a lone "_" neither');
    }
}
