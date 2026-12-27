<?php

namespace Modules\AgencyApp\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * THE AGENCY READ ENDPOINTS TOOK THE ID OFF THE URL AND NEVER LOOKED AT WHO ASKED.
 *
 * Code under test:
 *   Modules/AgencyApp/Http/Controllers/Api/V2/AgencyController.php
 *     view / agencyDetails / history / admin / star / heroes / agencyTargetDetails
 *   Modules/AgencyApp/Traits/AuthorizesAgencyAccess.php
 *   Modules/AgencyApp/Transformers/Api/V1/AgencyDetailsResource.php
 *
 * Five GET routes passed {id} straight through to AgencyService::find()/stars()/
 * heroes() with no comparison against the caller. Any authenticated account -
 * including one that belongs to no agency at all - read any agency: its member
 * list, its admins, and per-user gift totals carried by name and uid.
 *
 * target-details was worse and differently broken: it ignored the URL id, read
 * the caller's own agency_id, and returned every member's dollar salary plus the
 * agency's rate share. The owner's ruling is that a member host sees the host
 * centre and nothing else - not the general screen of a foreign agency, and not
 * the target screen at all. So target-details is managers only.
 *
 * Locked here:
 *   1. a member of agency A is refused agency B's details / stars / heroes /
 *      admins / history, and so is a user with no agency at all;
 *   2. that same member still reads their OWN agency - the fix is a boundary,
 *      not a blackout;
 *   3. a plain member is refused target-details even for their own agency;
 *   4. the owner and a requestManger keep everything;
 *   5. target-details is cached per caller, not per agency - two managers of
 *      the same agency must not be served each other's personal block;
 *   6. details and show no longer share one cache key, so whichever ran first
 *      stops deciding whether `admins` exists.
 */
class AgencyReadAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    private int $agencyA;
    private int $agencyB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);

        // agencyDetails/view bail out with 400 unless the feature flag is warm.
        Cache::put('host_agency', true, 600);
        Cache::put('agencies', true, 600);

        $this->agencyA = $this->makeAgency('QA Authz Agency A');
        $this->agencyB = $this->makeAgency('QA Authz Agency B');
    }

    /** A host agency (type=1 - the global HostAgencyScope only ever sees those). */
    private function makeAgency(string $name): int
    {
        return DB::table('agencies')->insertGetId([
            'type'       => 1,
            'owner_id'   => 0,
            'name'       => $name,
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeUser(?int $agencyId, string $label): int
    {
        return DB::table('users')->insertGetId([
            'name'       => $label,
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
            'agency_id'  => $agencyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function actAs(int $userId): void
    {
        Sanctum::actingAs(User::find($userId));
    }

    private function makeOwner(int $agencyId, string $label): int
    {
        $id = $this->makeUser($agencyId, $label);
        DB::table('agencies')->where('id', $agencyId)->update(['app_owner_id' => $id]);

        return $id;
    }

    private function makeManager(int $agencyId, string $label): int
    {
        $id = $this->makeUser($agencyId, $label);
        DB::table('agency_user_jobs')->insert([
            'user_id'    => $id,
            'agency_id'  => $agencyId,
            'type'       => 'requestManger',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * The reads that stay private to the agency: its own screens, its month
     * history, its spender leaderboard.
     */
    private function privateReadRoutes(int $agencyId): array
    {
        return [
            'details' => "/api/agencies/details/{$agencyId}",
            'heroes'  => "/api/agencies/heroes/{$agencyId}",
            'history' => "/api/agencies/history/{$agencyId}",
        ];
    }

    /**
     * The two lists the visit-an-agency screen opens (ShowHostsAgency ->
     * adminsScreen / starsScreen). Owner, 2026-09-14: a visitor must see them.
     */
    private function publicRosterRoutes(int $agencyId): array
    {
        return [
            'stars'  => "/api/agencies/stars/{$agencyId}",
            'admins' => "/api/agencies/admins/{$agencyId}",
        ];
    }

    /** Everything a member of another agency must still be refused. */
    private function readRoutes(int $agencyId): array
    {
        return $this->privateReadRoutes($agencyId) + $this->publicRosterRoutes($agencyId);
    }

    public function test_a_member_of_one_agency_cannot_read_another_agency(): void
    {
        $this->makeOwner($this->agencyB, 'QA Authz Owner B');
        $this->actAs($this->makeUser($this->agencyA, 'QA Authz Member A'));

        foreach ($this->privateReadRoutes($this->agencyB) as $name => $url) {
            $this->getJson($url)->assertStatus(403, "{$name} still serves a foreign agency");
        }
    }

    public function test_a_user_with_no_agency_cannot_read_any_agency(): void
    {
        $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $this->actAs($this->makeUser(null, 'QA Authz Outsider'));

        foreach ($this->privateReadRoutes($this->agencyA) as $name => $url) {
            $this->getJson($url)->assertStatus(403, "{$name} is open to a complete stranger");
        }
    }

    /**
     * The half that matters as much as the refusal: a host still reads the
     * agency they actually belong to. A security change that blanks the host's
     * own screens is not a fix, it is a different outage.
     */
    public function test_a_member_still_reads_their_own_agency(): void
    {
        $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $this->actAs($this->makeUser($this->agencyA, 'QA Authz Member A'));

        foreach ($this->readRoutes($this->agencyA) as $name => $url) {
            $this->getJson($url)->assertOk("{$name} locked the host out of their own agency");
        }
    }

    public function test_a_member_is_refused_the_target_screen_even_in_their_own_agency(): void
    {
        $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $member = $this->makeUser($this->agencyA, 'QA Authz Member A');

        // A colleague with a salary the member must never be shown.
        $this->makeUser($this->agencyA, 'QA Authz Colleague');

        $this->actAs($member);

        $this->getJson("/api/agencies/target-details/{$this->agencyA}")
            ->assertStatus(403);
    }

    public function test_the_owner_and_a_request_manager_keep_the_target_screen(): void
    {
        $owner   = $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $manager = $this->makeManager($this->agencyA, 'QA Authz Manager A');

        foreach (['owner' => $owner, 'manager' => $manager] as $who => $id) {
            $this->actAs($id);
            $this->getJson("/api/agencies/target-details/{$this->agencyA}")
                ->assertOk("the {$who} lost the target screen");
        }
    }

    public function test_a_manager_of_one_agency_is_refused_anothers_target_screen(): void
    {
        $this->makeOwner($this->agencyB, 'QA Authz Owner B');
        $this->actAs($this->makeManager($this->agencyA, 'QA Authz Manager A'));

        $this->getJson("/api/agencies/target-details/{$this->agencyB}")
            ->assertStatus(403);
    }

    /**
     * agencyTarget() builds a `user` block out of the CALLER (their days, their
     * live minutes, their id image). The key was "agency_target_{agency}_{y}_{m}",
     * so the first manager through the door had their personal block served to
     * every other manager for ten minutes.
     */
    public function test_the_target_payload_is_cached_per_caller_not_per_agency(): void
    {
        $owner   = $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $manager = $this->makeManager($this->agencyA, 'QA Authz Manager A');

        // The personal block carries the caller's own live minutes, so give the
        // two managers different ones - otherwise both blocks are all zeroes
        // and a poisoned cache is indistinguishable from a clean one.
        DB::table('live_times')->insert([
            'uid'        => $manager,
            'hours'      => 7,
            'days'       => 1,
            'start_time' => now()->subHours(7)->timestamp,
            'end_time'   => now()->timestamp,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actAs($owner);
        $first = $this->getJson("/api/agencies/target-details/{$this->agencyA}")
            ->assertOk()->json('data.user');

        $this->actAs($manager);
        $second = $this->getJson("/api/agencies/target-details/{$this->agencyA}")
            ->assertOk()->json('data.user');

        $this->assertSame(0, (int) $first['minutes']);
        $this->assertSame(
            420,
            (int) $second['minutes'],
            'the second manager was served the first manager personal block out of the cache'
        );
    }

    /**
     * `page` was missing from the target cache key as well, so page 2 was
     * answered out of page 1's entry and the manager's member list stopped
     * after the first ten rows.
     */
    public function test_the_target_list_can_reach_its_second_page(): void
    {
        $owner = $this->makeOwner($this->agencyA, 'QA Authz Owner A');

        // agencyUsers() pages at 10, so twelve members genuinely spill over.
        for ($i = 0; $i < 12; $i++) {
            $this->makeUser($this->agencyA, sprintf('QA Authz Member %02d', $i));
        }

        $this->actAs($owner);

        $ids = static fn (array $rows) => array_column($rows, 'id');

        $first = $ids($this->getJson("/api/agencies/target-details/{$this->agencyA}?page=1")
            ->assertOk()->json('data.users_target'));
        $second = $ids($this->getJson("/api/agencies/target-details/{$this->agencyA}?page=2")
            ->assertOk()->json('data.users_target'));

        $this->assertNotEmpty($first);
        $this->assertNotEmpty($second, 'page 2 came back empty - the list can never grow');
        $this->assertEmpty(
            array_intersect($first, $second),
            'page 2 was answered out of page 1 cache entry'
        );
    }

    /**
     * `details` and `show` wrote two different shapes to
     * "agency_gifts_{id}_{y}_{m}". `details` reads ['stars','heroes','admins'];
     * `show` writes ['target','stars','heroes']. Whichever ran first inside the
     * ten-minute window decided whether the details screen had an admins list.
     */
    public function test_show_no_longer_overwrites_the_details_gift_cache(): void
    {
        $owner = $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $this->makeManager($this->agencyA, 'QA Authz Manager A');
        $this->actAs($owner);

        // Prime the collision from the other side first.
        $this->getJson("/api/agencies/show?id={$this->agencyA}")->assertOk();

        $admins = $this->getJson("/api/agencies/details/{$this->agencyA}")
            ->assertOk()
            ->json('data.admins');

        $this->assertNotNull($admins, 'details lost its admins list to the show cache entry');
        $this->assertCount(1, $admins, 'the agency admin vanished from the details screen');
    }

    /**
     * ?id= on `show` was the same open door, spelled differently. Owner 11-20: the page itself is open to every user, so a foreign agency answers
     * with the public page - and with the keys of the agency's own people (phone, target, admins, gift logs) absent (AgencyPublicShowTest).
     */
    public function test_show_pointed_at_a_foreign_agency_is_the_public_page_not_the_full_one(): void
    {
        $this->makeOwner($this->agencyB, 'QA Authz Owner B');
        $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $this->actAs($this->makeUser($this->agencyA, 'QA Authz Member A'));

        $foreign = $this->getJson("/api/agencies/show?id={$this->agencyB}")->assertOk()->json('data');
        $this->assertSame($this->agencyB, $foreign['id']);
        $this->assertArrayNotHasKey('phone', $foreign);
        $this->assertArrayNotHasKey('target', $foreign);
        $this->assertArrayHasKey('phone', $this->getJson("/api/agencies/show?id={$this->agencyA}")->assertOk()->json('data'));
    }

    /**
     * user_agency_status told the app "you are an admin here" from an UNSCOPED
     * lookup: any job row anywhere counted. An admin of agency A reading agency
     * B was handed 1 and the app unlocked B's management actions.
     */
    public function test_admin_status_does_not_follow_a_manager_into_another_agency(): void
    {
        $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $manager = $this->makeManager($this->agencyA, 'QA Authz Manager A');

        // Same person also holds a plain membership seat in B, so they are
        // allowed to READ B - but they do not manage it.
        DB::table('users')->where('id', $manager)->update(['agency_id' => $this->agencyB]);
        $this->makeOwner($this->agencyB, 'QA Authz Owner B');

        $this->actAs($manager);

        $status = $this->getJson("/api/agencies/details/{$this->agencyB}")
            ->assertOk()
            ->json('data.user_agency_status');

        $this->assertSame(3, $status, 'a manager of agency A was announced as an admin of agency B');
    }

    /**
     * VISITING AN AGENCY: THE TWO ROSTER BUTTONS MUST OPEN.
     *
     * Owner, 2026-09-14 (دخلت على وكالة مش بتاعتي): tapping an agency picture
     * and then Agency Stars, or Agency Admins, answered 403
     * api_responses.notAdmin, because both asked belongsToAgency().
     *
     * Nothing is disclosed by opening them: POST /api/agencies/filter already
     * renders the identical admins list and star leaderboard, for every agency
     * at once, to any authenticated account (FilterAgencyResource keys 'admins'
     * and 'star', through the same two resource classes).
     */
    public function test_a_visitor_reads_the_stars_and_admins_of_an_agency_they_do_not_belong_to(): void
    {
        $ownerB = $this->makeOwner($this->agencyB, 'QA Authz Owner B');
        $this->makeManager($this->agencyB, 'QA Authz Manager B');
        $star = $this->makeUser($this->agencyB, 'QA Authz Star B');

        DB::table('gift_logs')->insert([
            'agency_id'    => $this->agencyB,
            'giftId'       => 1, 'giftName' => 'QA',
            'giftNum'      => 1,
            'giftPrice'    => 500,
            'roomowner_id' => $ownerB,
            'sender_id'    => $ownerB,
            'receiver_id'  => $star,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $this->actAs($this->makeUser($this->agencyA, 'QA Authz Visitor From A'));

        $admins = $this->getJson("/api/agencies/admins/{$this->agencyB}")
            ->assertOk()->json('data');
        $this->assertSame(
            ['QA Authz Manager B'],
            array_column($admins, 'name'),
            'the visitor was not shown the agency admins'
        );

        $stars = $this->getJson("/api/agencies/stars/{$this->agencyB}")
            ->assertOk()->json('data');
        $this->assertSame(
            ['QA Authz Star B'],
            array_column($stars, 'name'),
            'the visitor was not shown the agency stars'
        );
    }

    /** A user with no agency at all is still a legitimate visitor. */
    public function test_a_user_with_no_agency_can_read_the_roster_lists(): void
    {
        $this->makeOwner($this->agencyA, 'QA Authz Owner A');
        $this->actAs($this->makeUser(null, 'QA Authz Outsider'));

        foreach ($this->publicRosterRoutes($this->agencyA) as $name => $url) {
            $this->getJson($url)->assertOk("{$name} is still closed to a visitor");
        }
    }

    /**
     * Public does not mean unbounded: the id is still resolved through Agency's
     * global scopes, so a soft-deleted agency, a shipping agency reached through
     * a host route, and an id that never existed all answer "agency not found"
     * instead of an empty 200.
     */
    public function test_the_roster_lists_refuse_an_agency_that_is_not_visible(): void
    {
        $this->actAs($this->makeUser(null, 'QA Authz Outsider'));

        DB::table('agencies')->where('id', $this->agencyB)->update(['deleted_at' => now()]);
        $shipping = DB::table('agencies')->insertGetId([
            'type'       => 2,
            'owner_id'   => 0,
            'name'       => 'QA Authz Shipping',
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$this->agencyB, $shipping, 987654321] as $agencyId) {
            foreach ($this->publicRosterRoutes($agencyId) as $name => $url) {
                $this->getJson($url)->assertStatus(
                    404,
                    "{$name} served agency {$agencyId}, which this route must not see"
                );
            }
        }
    }

    /**
     * The roster opening must not have leaked a write, and must not have moved
     * the money screens: the visitor still cannot reach target-details and
     * still cannot rename the agency whose roster they just read.
     */
    public function test_the_visitor_gains_no_management_rights(): void
    {
        $this->makeOwner($this->agencyB, 'QA Authz Owner B');
        $this->actAs($this->makeUser($this->agencyA, 'QA Authz Visitor From A'));

        $this->getJson("/api/agencies/stars/{$this->agencyB}")->assertOk();

        $this->getJson("/api/agencies/target-details/{$this->agencyB}")->assertStatus(403);
        $this->postJson("/api/agencies/{$this->agencyB}", ['name' => 'QA Authz Hijacked']);

        $this->assertSame(
            'QA Authz Agency B',
            DB::table('agencies')->where('id', $this->agencyB)->value('name'),
            'a visitor renamed an agency whose roster they were allowed to read'
        );
    }
}
