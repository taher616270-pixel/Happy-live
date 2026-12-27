<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\Common;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\AgencyApp\Http\Controllers\web\RequestAgencyController;
use ReflectionMethod;

/**
 * POST /api/create-agency (Modules\AgencyApp\Http\Controllers\Api\V2\AgencyAppController
 * -> Modules\AgencyApp\Services\Domain\AgencyService::create()) has never written
 * agencies.country_id. Every app-submitted request landed with it NULL, and
 * Modules\AgencyApp\Http\Controllers\web\RequestAgencyController::grid() -- the
 * pending-requests screen at /admin/request-agencies -- scopes a
 * country-restricted admin with:
 *
 *     ->when($countryID, fn ($q) => $q->whereIn('country_id', $countryID))
 *
 * A NULL row never matches a whereIn, at any scope, so the request was
 * invisible to every country-restricted admin from the moment it was
 * submitted, until someone with unrestricted access happened to notice it and
 * assign a BD by hand.
 *
 * The scoped actor here is REGION-type, not country-type:
 * Common::filteredAreaIds() -> areaCountries() -> resolveRegionAccount() only
 * resolves RegionAccount / SubRegionAccount rows (Modules\AdminPositions\Region\Entities), so
 * a country-type admin_user gets an EMPTY scope back -- which this same
 * helper treats as "unrestricted" (see filterCountryIds()'s own doc: "[] means
 * no restriction"). A country-type fixture would make this guard pass even on
 * the unfixed code, for the wrong reason.
 *
 * The guard drives grid() directly (via reflection, the same technique
 * AgencyRequestFormPhantomColumnTest::formColumns() uses) rather than over
 * HTTP: App\Http\Middleware\AuthenticateWeb force-logs-out and redirects any
 * type=region session that reaches /admin/* (PORTALS['admin']['types'] is
 * ['employee'] only -- region/sub_region own /region/* instead), so a real GET
 * to /admin/request-agencies never reaches this controller for this actor
 * type. That portal boundary is real and pre-existing, and it means
 * Common::filteredAreaIds()'s scoped branch can never actually restrict
 * anyone who can reach this specific screen today -- a related gap, out of
 * this fix's scope, reported rather than patched. Calling grid() directly
 * exercises the exact production query this bug lives in without that
 * unrelated boundary standing in the way.
 *
 * Fix: Modules\AgencyApp\Observers\AgencyObserver::backfillCountryFromOwner(), called from
 * created(), sets agencies.country_id from the owning user's own country_id --
 * the same source Modules\AgencyApp\Http\Controllers\Admin\AgencyController's admin form already
 * falls back to when the BD being assigned carries no country of its own.
 */
class AgencyRequestCountryVisibleToRegionManagerTest extends RegressionTestCase
{
    /** @var array<int, string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['additional_infos', 'regions', 'region_countries'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        // Common::upload() and LetterAvatarService both write to the web disk;
        // this fixture must not leave files behind on the real one.
        Storage::fake(Common::webDisk());
    }

    private function applicant(int $countryId): User
    {
        $user = $this->makeUser(['is_bd' => 0, 'agency_id' => null]);
        // AgencyRequestSurvivesNotificationFailureTest::applicant() does the same:
        // the factory's default uid is not guaranteed unique across fixtures.
        $user->forceFill(['uid' => $user->id])->save();
        DB::table('users')->where('id', $user->id)->update(['country_id' => $countryId]);

        return $user->fresh();
    }

    private function authenticate(User $user): self
    {
        $this->tokens[$user->id] ??= $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        // Laravel\Sanctum's RequestGuard memoizes the resolved user on the guard
        // instance, and Auth::guard('sanctum') is itself memoized on the
        // AuthManager for the life of the container -- which, unlike a real
        // request, spans every simulated request made within one test method.
        // Without this, a second applicant's request still resolved to the
        // FIRST applicant's id despite carrying a different, correct bearer
        // token, and inherited their just-created pending agency ("you already
        // applied").
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $this->tokens[$user->id]);
    }

    /** @return int the created agency's id */
    private function submitAgencyRequest(User $applicant, string $agencyName): int
    {
        $response = $this->authenticate($applicant)->post('/api/create-agency', [
            'name'       => $agencyName,
            'phone'      => '0100000' . $applicant->id,
            'apps'       => 'meow',
            'salary'     => 500,
            'host'       => 20,
            'country'    => 'Egypt',
            'face_image' => UploadedFile::fake()->image('face.jpg'),
            'back_image' => UploadedFile::fake()->image('back.jpg'),
        ]);

        $response->assertStatus(200);
        $this->assertTrue((bool) $response->json('success'), 'the request must be accepted: ' . $response->getContent());

        return (int) DB::table('agencies')->where('app_owner_id', $applicant->id)->value('id');
    }

    private function countryId(string $label): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => $label . '-' . uniqid(),
            'e_name'     => $label . '-' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * A region admin_user, scoped to exactly one country through
     * regions.manager_id -> region_countries -- the chain
     * RegionAccount::countriesQuery() actually reads. Building only the pivot
     * row leaves the scope empty and this guard would prove nothing.
     */
    private function regionManagerScopedTo(int $countryId): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-region-' . $suffix,
            'password'   => Hash::make('qa-region-probe-pwd'),
            'name'       => 'QA Region Manager',
            'type'       => 'region',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $regionId = (int) DB::table('regions')->insertGetId([
            'name'       => 'qa-region-' . $suffix,
            'manager_id' => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('region_countries')->insert([
            'region_id'  => $regionId,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = Admin::findOrFail($adminId);

        $this->assertSame(
            [$countryId],
            Common::areaIdsFor($admin->id),
            'fixture sanity: the region scope must contain exactly this country, or the guard proves nothing.'
        );

        return $admin;
    }

    /**
     * The ids of every agency Modules\AgencyApp\Http\Controllers\web\RequestAgencyController's
     * own pending-requests grid would list for the currently authenticated admin.
     * Drives the real, unmodified grid() -- see the class docblock for why this
     * is reflection rather than an HTTP GET.
     */
    private function pendingRequestIdsVisibleToCurrentAdmin(): array
    {
        $controller = new RequestAgencyController();
        $method = new ReflectionMethod($controller, 'grid');
        $method->setAccessible(true);

        $grid = $method->invoke($controller);

        return collect($grid->model()->buildData(false))->pluck('id')->all();
    }

    public function test_country_manager_sees_a_new_api_request_from_their_own_country(): void
    {
        $mine    = $this->countryId('qa-visible-mine');
        $foreign = $this->countryId('qa-visible-foreign');

        $mineAgencyId = $this->submitAgencyRequest($this->applicant($mine), 'QA-MINE-AGENCY-' . uniqid());
        $foreignAgencyId = $this->submitAgencyRequest($this->applicant($foreign), 'QA-FOREIGN-AGENCY-' . uniqid());

        $this->assertSame(
            $mine,
            (int) DB::table('agencies')->where('id', $mineAgencyId)->value('country_id'),
            'the request must carry the applicant\'s own country -- this is the write-side half of the fix'
        );

        $actor = $this->regionManagerScopedTo($mine);
        AdminFacade::guard()->setUser($actor);

        $visibleIds = $this->pendingRequestIdsVisibleToCurrentAdmin();

        $this->assertContains(
            $mineAgencyId,
            $visibleIds,
            'the request from the region manager\'s own country must be in their pending-requests queue'
        );
        $this->assertNotContains(
            $foreignAgencyId,
            $visibleIds,
            'a request from an unrelated country must not leak into this manager\'s queue'
        );
    }
}
