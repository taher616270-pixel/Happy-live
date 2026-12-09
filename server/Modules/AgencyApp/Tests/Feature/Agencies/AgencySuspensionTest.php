<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Support\Withdrawal\HostAgencyWithdrawerKind;
use Tests\TestCase;

/**
 * Owner 11-13: a suspended host agency (the platform admin's frozen switch) is closed to its owner and its managers - its page, its reports,
 * its wallet log, its requests, its edit (agency.owner.active) and its withdrawal - while its hosts work on as before.
 */
class AgencySuspensionTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * The agencies routes a suspended agency's owner still uses as a user of his own (owner 11-13: he cannot get into his agency, not out of the
     * app): his own wallet log, diamonds and exchange, his host center, leaving or joining an agency, applying for one, the app admin's request
     * screens, the panel's pickers. EVERY other agencies route carries agency.owner.active: a new route is guarded unless it is written here.
     */
    private const PERSONAL_ROUTES = [
        'create-agency', 'action-request-agency', 'all-agency-request', 'cancel-request-createAgency', 'agency-request-info',
        'agencies/request-leave-agency', 'agencies/wallet-log', 'agencies/filter', 'agencies/host-reports', 'get-invite-agency', 'action-invite-agency',
        'user_info/getTimes', 'agency-badges', 'agencies/join_request', 'agencies/all-targets', 'agencies/old-agencies', 'user-statistics',
        'search/users3', 'search/users5', 'search/app-manger', 'search/app-manager', 'search/agencies', 'search/country-agencies', 'search/host-agency',
        'exchange/list', 'exchange/v2/list', 'exchange/make', 'exchange/v2/make', 'exchange/logs',
        'wallets/exchange/list', 'wallets/exchange/v2/list', 'wallets/exchange/make', 'wallets/exchange/v2/make', 'wallets/exchange/logs', 'wallets/diamonds-statistic',
    ];

    private int $agency;

    private User $owner;

    private User $manager;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        $this->owner = User::factory()->create();
        $this->manager = User::factory()->create();
        Schema::disableForeignKeyConstraints();
        $this->agency = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-SUSPEND-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $this->owner->id, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->whereIn('id', [$this->owner->id, $this->manager->id])->update(['agency_id' => $this->agency]);
        DB::table('agency_user_jobs')->insert(['user_id' => $this->manager->id, 'agency_id' => $this->agency, 'type' => 'requestManger', 'created_at' => now(), 'updated_at' => now()]);
        $this->host = User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        DB::table('agency_wallets')->insert(['agency_id' => $this->agency, 'balance' => 50, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** uri => method of every api route of the agencies feature, and whether it carries agency.owner.active */
    private function agencyRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/') && str_starts_with((string) $route->getActionName(), 'Modules\\AgencyApp\\')) {
                $routes[$route->uri()] = [array_values(array_diff($route->methods(), ['HEAD']))[0], in_array('agency.owner.active', $route->gatherMiddleware(), true)];
            }
        }
        ksort($routes);

        return $routes;
    }

    /** uri => method of every api route that carries agency.owner.active */
    private function guardedRoutes(): array
    {
        return array_map(fn (array $r) => $r[0], array_filter($this->agencyRoutes(), fn (array $r) => $r[1]));
    }

    /** Adam: compared with every agencies route there is, not a list written by hand - each is guarded, or a route of the user's own */
    public function test_every_agencies_route_is_guarded_but_a_users_own(): void
    {
        $unguarded = [];
        foreach ($this->agencyRoutes() as $uri => [$method, $guarded]) {
            $short = preg_replace('#^api/(v\d+/)?#', '', $uri);
            if (! $guarded) {
                $unguarded[] = $short;
            }
            $this->assertFalse($guarded && in_array($short, self::PERSONAL_ROUTES, true), "{$short} is a user's own route: it must stay open");
        }
        sort($unguarded);
        $personal = self::PERSONAL_ROUTES;
        sort($personal);
        $this->assertSame($personal, $unguarded, 'an agencies route that is not a user\'s own carries agency.owner.active');
        $this->assertSame(29, count($this->guardedRoutes()), "the 14 screens of 1.7.29 and the 15 of the review");
    }

    public function test_the_owner_and_a_manager_of_a_suspended_agency_open_none_of_its_screens(): void
    {
        foreach (['owner' => $this->owner, 'manager' => $this->manager] as $who => $user) {
            Sanctum::actingAs($user);
            foreach ($this->guardedRoutes() as $uri => $method) {
                $response = $this->json($method, '/' . str_replace(['{id}'], [(string) $this->agency], $uri));
                $this->assertSame(403, $response->getStatusCode(), "{$who}: {$method} {$uri}");
                $this->assertSame(__('agencyapp::api_responses.agency_suspended'), $response->json('message'), "{$who}: {$uri}");
            }
        }
    }

    public function test_a_host_of_the_suspended_agency_works_on_and_the_owner_comes_back_when_it_is_lifted(): void
    {
        $agencyData = '/' . array_search('GET', array_filter($this->guardedRoutes(), fn ($m, $uri) => str_ends_with($uri, 'agency-data'), ARRAY_FILTER_USE_BOTH), true);

        // a host's own screens carry no such guard: his host center answers him
        Sanctum::actingAs($this->host);
        $this->assertNotSame(403, $this->postJson('/api/agencies/host-reports', [])->getStatusCode(), 'a host of a suspended agency');
        $this->assertNotSame(403, $this->getJson($agencyData)->getStatusCode(), 'a host owns nothing: the guard is not his');

        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 0]);
        Sanctum::actingAs($this->owner);
        $this->assertNotSame(403, $this->getJson($agencyData)->getStatusCode(), 'lifted: the owner opens his agency again');
    }

    /** every agency route there is (Youssef): only the owner's screens carry the guard, so a member of the suspended agency meets none of it */
    public function test_a_member_of_the_suspended_agency_meets_the_guard_on_no_route(): void
    {
        Sanctum::actingAs($this->host);
        $walked = 0;
        foreach (Route::getRoutes() as $route) {
            $action = (string) ($route->getActionName() ?? '');
            if (! str_starts_with($route->uri(), 'api/') || ! str_starts_with($action, 'Modules\\AgencyApp\\')) {
                continue;
            }
            $method = array_values(array_diff($route->methods(), ['HEAD']))[0];
            $response = $this->json($method, '/' . preg_replace('/\{[^}]+\}/', (string) $this->agency, $route->uri()));
            $this->assertNotSame(__('agencyapp::api_responses.agency_suspended'), $response->json('message'), "{$method} {$route->uri()}");
            $walked++;
        }
        $this->assertGreaterThan(count(self::PERSONAL_ROUTES), $walked, 'the agency routes were walked');
    }

    public function test_a_suspended_agency_withdraws_nothing(): void
    {
        $kind = new HostAgencyWithdrawerKind();
        try {
            DB::transaction(fn () => $kind->reserve($this->agency, '10.00', 990501));
            $this->fail('a suspended agency held a withdrawal');
        } catch (\Modules\Withdrawal\Services\WithdrawalRefused $refused) {
            $this->assertSame('not_allowed', $refused->getMessage());
        }
        $this->assertEquals(0, (float) DB::table('agency_wallets')->where('agency_id', $this->agency)->value('pending_amount'));
        $this->assertNull($kind->requesterSourceId($this->owner), 'a suspended agency is no withdrawer');

        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 0]);
        DB::transaction(fn () => $kind->reserve($this->agency, '10.00', 990502));
        $this->assertEquals(10, (float) DB::table('agency_wallets')->where('agency_id', $this->agency)->value('pending_amount'), 'the control: lifted, it holds');
        $this->assertSame($this->agency, $kind->requesterSourceId($this->owner));
    }

    /**
     * Adam S1: the legacy door (POST wallets/withdraw, source agency) holds nothing for a suspended agency's owner or manager. Since
     * Withdrawal 1.3.0 (2ed185dbd7, 11-13, the afternoon of the day this test was written) that door answers every published old app 410
     * "update the app to withdraw" and holds nothing for anybody, suspended or not: its "lifted, it holds" control was red from then on
     * (agency suspension card, 11-19). The control is now the layer that still holds - the legacy source itself, which settles the old
     * requests - and the door is pinned to hold nothing either way. A lifted agency withdraws through the withdrawal screen
     * (test_a_suspended_agency_withdraws_nothing, above).
     */
    public function test_the_legacy_withdraw_door_holds_nothing_for_a_suspended_agency(): void
    {
        foreach (['withdraw_from_day' => '1', 'withdraw_to_day' => '31'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'updated_at' => now(), 'created_at' => now()]);
            Cache::forget($k);
        }
        DB::table('users')->whereIn('id', [$this->owner->id, $this->manager->id])->update(['is_host' => 1]);
        $type = (int) DB::table('payment_withdraw_types')->insertGetId(['name' => 'QA-M', 'name_en' => 'QA-M', 'min_value' => 1, 'exchange_rate' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $pending = fn (): float => (float) DB::table('agency_wallets')->where('agency_id', $this->agency)->value('pending_amount');
        $ask = fn (User $as) => $this->actingAsSanctum($as)->postJson('/api/wallets/withdraw', ['amount' => 10, 'payment_withdraw_type_id' => $type, 'source' => 'agency', 'fields' => []]);

        foreach (['owner' => $this->owner, 'manager' => $this->manager] as $who => $user) {
            $ask($user);
            $this->assertSame(0.0, $pending(), "{$who} of a suspended agency held its dollars");
        }
        $this->assertNull((new \Modules\AgencyApp\Services\Agencies\AgencyWithdrawalSource())->requesterSourceId($this->owner->fresh()));
        // each layer on its own (the mutants of one were hidden by the other): neither the owner nor a manager is a withdrawer, and the
        // hold itself is refused whatever named the agency
        $legacy = new \Modules\AgencyApp\Services\Agencies\AgencyWithdrawalSource();
        $this->assertNull($legacy->requesterSourceId($this->manager->fresh()), 'a manager of a suspended agency is no withdrawer');
        try {
            DB::transaction(fn () => $legacy->reserve($this->agency, 10, 990703));
            $this->fail('the legacy hold of a suspended agency went');
        } catch (\RuntimeException $refused) {
            $this->assertSame(__('agencyapp::api_responses.agency_suspended'), $refused->getMessage());
        }
        $this->assertSame(0.0, $pending());

        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 0]);
        // lifted: the old door still holds nothing (it is gone for every old app: 410, update the app)
        $ask($this->owner)->assertStatus(410);
        $this->assertSame(0.0, $pending(), 'the old door held money: it is gone for everybody since Withdrawal 1.3.0');
        // the control: lifted, the legacy source holds again, and the owner is its withdrawer
        DB::transaction(fn () => $legacy->reserve($this->agency, 10, 990704));
        $this->assertSame(10.0, $pending(), 'the control: lifted, the source holds');
        $this->assertSame($this->agency, $legacy->requesterSourceId($this->owner->fresh()));
    }

    private function actingAsSanctum(User $user): static
    {
        Sanctum::actingAs($user->fresh());

        return $this;
    }

    /** a request made before the suspension: approving it waits for the suspension to be lifted, rejecting it gives the hold back (both doors) */
    public function test_a_request_held_before_the_suspension_is_rejected_not_approved_while_suspended(): void
    {
        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 0]);
        $kind = new HostAgencyWithdrawerKind();
        $legacy = new \Modules\AgencyApp\Services\Agencies\AgencyWithdrawalSource();
        DB::transaction(fn () => $kind->reserve($this->agency, '10.00', 990701));
        DB::transaction(fn () => $legacy->reserve($this->agency, '5.00', 990702));
        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 1]);
        $pending = fn (): float => (float) DB::table('agency_wallets')->where('agency_id', $this->agency)->value('pending_amount');

        try {
            $kind->settle($this->agency, '10.00', true, 990701);
            $this->fail('approved while suspended');
        } catch (\Modules\Withdrawal\Services\WithdrawalRefused $refused) {
            $this->assertSame('suspended', $refused->reason);
        }
        try {
            $legacy->settle($this->agency, '5.00', true, 990702);
            $this->fail('approved while suspended (legacy)');
        } catch (\RuntimeException $refused) {
            $this->assertSame(__('agencyapp::api_responses.agency_suspended_lift_first'), $refused->getMessage());
        }
        $this->assertSame(15.0, $pending(), 'nothing settled');

        $kind->settle($this->agency, '10.00', false, 990701);
        $legacy->settle($this->agency, '5.00', false, 990702);
        $this->assertSame(0.0, $pending(), 'rejected while suspended: the holds came back');
    }

    /** the guard judges only a suspended HOST agency the caller owns or manages, that is not deleted (Adam's mutants M5, M6, M7) */
    public function test_the_guard_judges_only_a_live_suspended_host_agency_owned_or_managed(): void
    {
        $agencyData = '/' . array_search('GET', array_filter($this->guardedRoutes(), fn ($m, $uri) => str_ends_with($uri, 'agency-data'), ARRAY_FILTER_USE_BOTH), true);
        $suspendedMessage = __('agencyapp::api_responses.agency_suspended');
        $blocked = function (User $user) use ($agencyData, $suspendedMessage): bool {
            Sanctum::actingAs($user->fresh());

            return $this->getJson($agencyData)->json('message') === $suspendedMessage;
        };
        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 0]);

        // M5: a suspended charge agency (type 2) of the same owner is not his host agency
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert(['name' => 'QA-SUSPEND-CHARGE-' . uniqid(), 'type' => 2, 'country_id' => 0, 'app_owner_id' => $this->owner->id, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();
        $this->assertFalse($blocked($this->owner), 'a suspended charge agency does not close his host agency');

        // M6: a deleted suspended host agency he owned closes nothing
        $other = User::factory()->create();
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert(['name' => 'QA-SUSPEND-GONE-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $other->id, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 1, 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        Schema::enableForeignKeyConstraints();
        $this->assertFalse($blocked($other), 'a deleted agency');

        // M7: a job that is not requestManger is no management
        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 1]);
        $admin = User::factory()->create(['agency_id' => $this->agency]);
        DB::table('agency_user_jobs')->insert(['user_id' => $admin->id, 'agency_id' => $this->agency, 'type' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse($blocked($admin), 'an admin job is not a manager');
        $this->assertTrue($blocked($this->manager), 'the control: a requestManger is');
    }

    /** M14: an agency that is not approved (status other than 1) holds nothing either */
    public function test_an_agency_not_approved_holds_nothing(): void
    {
        DB::table('agencies')->where('id', $this->agency)->update(['is_frozen' => 0, 'status' => 0]);
        try {
            DB::transaction(fn () => (new HostAgencyWithdrawerKind())->reserve($this->agency, '10.00', 990801));
            $this->fail('an agency not approved held a withdrawal');
        } catch (\Modules\Withdrawal\Services\WithdrawalRefused $refused) {
            $this->assertSame('not_allowed', $refused->reason);
        }
    }
}
