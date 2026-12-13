<?php

namespace Modules\AgencyApp\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Owner 11-20 (a user opened a host's profile, tapped his agency card and got "something went wrong": `GET api/agencies/show?id=` was a 403 for
 * anybody who is not a member or a manager). The page of an agency is open to every user: name, logo, notice, bio, type, how many members, and its
 * owner's name and picture. What is the agency's own - its phone, its month's target, its gift logs, its admins and members, the owner's phone
 * and diamonds - stays for its members and managers. The visitor's answer is a whitelist, so a field added to the full page later is not public.
 */
class AgencyPublicShowTest extends TestCase
{
    use DatabaseTransactions;

    private const AGENCY_PHONE = '+201555000111';

    private const OWNER_PHONE = '+201555000222';

    private int $agency;

    private int $owner;

    private int $member;

    /** @var array<int,int> app user id => his admin_users row */
    private array $bdRows = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        Cache::put('host_agency', true, 600);
        Cache::put('agencies', true, 600);

        $this->agency = (int) DB::table('agencies')->insertGetId([
            'type' => 1, 'owner_id' => 0, 'name' => 'QA PUBLIC AGENCY', 'phone' => self::AGENCY_PHONE, 'notice' => 'QA notice', 'contents' => 'QA bio', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->owner = $this->user($this->agency, 'QA Public Owner', ['phone' => self::OWNER_PHONE]);
        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => $this->owner]);
        $this->member = $this->user($this->agency, 'QA Public Member');
        // the month's private figures: a target row with diamonds nobody outside the agency may read
        DB::table('user_target_earnings')->insert([
            'user_id' => $this->member, 'user_agency_id' => $this->agency, 'month' => (int) now()->month, 'year' => (int) now()->year,
            'hours' => '7', 'days' => '3', 'achieved_diamond' => 7654321, 'earning_usd' => '4321.5000', 'agency_earning_usd' => '1234.5000',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(?int $agencyId, string $label, array $extra = []): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => $label, 'uid' => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10), 'status' => 1, 'agency_id' => $agencyId,
            'created_at' => now(), 'updated_at' => now(),
        ] + $extra);
    }

    private function actAs(int $userId): void
    {
        Sanctum::actingAs(User::findOrFail($userId));
    }

    public function test_a_user_who_is_in_no_agency_opens_the_page_and_gets_the_public_fields_only(): void
    {
        $this->actAs($this->user(null, 'QA Stranger'));

        $response = $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk();

        $data = $response->json('data');
        $this->assertEqualsCanonicalizing(['id', 'name', 'notice', 'img', 'agency_type', 'num_of_hosts', 'owner', 'user_agency_status', 'bio', 'country', 'admins', 'star', 'is_join_request'], array_keys($data), 'a whitelist');
        $this->assertSame($this->agency, $data['id']);
        $this->assertSame('QA PUBLIC AGENCY', $data['name']);
        $this->assertSame('QA notice', $data['notice']);
        $this->assertSame('QA bio', $data['bio']);
        $this->assertSame(2, $data['num_of_hosts'], 'the owner and the member');
        $this->assertSame(3, $data['user_agency_status'], 'a visitor');
        $this->assertEqualsCanonicalizing(['id', 'uid', 'name', 'profile'], array_keys($data['owner']));
        $this->assertSame('QA Public Owner', $data['owner']['name']);
    }

    /** the point: not one private value is anywhere in the answer, under any key */
    public function test_nothing_private_is_in_the_visitors_answer(): void
    {
        $this->actAs($this->user($this->otherAgency(), 'QA Visitor From Another Agency'));

        $body = (string) $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->getContent();

        foreach ([self::AGENCY_PHONE, self::OWNER_PHONE, '7654321', '7,654,321', '4321.5', '1234.5', 'QA Public Member'] as $private) {
            $this->assertStringNotContainsString($private, $body, "private: {$private}");
        }
        foreach (['"phone"', '"target"', '"diamonds"', '"heroes"', '"members"', '"total_members"', '"leave_mode"', 'target_usd', 'earning_usd', 'achieved_diamond'] as $key) {
            $this->assertStringNotContainsString($key, $body, "private key: {$key}");
        }
    }

    public function test_a_member_and_the_owner_still_get_the_full_page(): void
    {
        foreach ([$this->member, $this->owner] as $id) {
            $this->actAs($id);
            $data = $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data');
            foreach (['phone', 'target', 'admins', 'heroes', 'star', 'leave_mode'] as $key) {
                $this->assertArrayHasKey($key, $data, "the agency's own people keep {$key}");
            }
        }
    }

    /**
     * Owner 11-29 (the visitor's agency page): the country, who runs the agency, its top receivers and whether the viewer asked to join are in the
     * visitor's answer. `admins` and `star` are public: every user already gets both for every agency from agencies/filter. Not one private value
     * rides with them: the agency's phone, its month's target, its members and their earnings stay out.
     */
    public function test_the_visitor_gets_the_country_the_admins_and_the_join_state_and_still_nothing_private(): void
    {
        $country = (int) DB::table('countries')->insertGetId([
            'name' => 'QA Country', 'e_name' => 'QA Country', 'phone_code' => '999', 'language' => 'ar', 'iso' => 'QZ', 'iso3' => 'QAZ',
            'continent_name' => 'QA', 'e_continent_name' => 'QA', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('agencies')->where('id', $this->agency)->update(['country_id' => $country]);
        $admin = $this->user($this->agency, 'QA Public Admin');
        DB::table('agency_user_jobs')->insert(['agency_id' => $this->agency, 'user_id' => $admin, 'type' => 'requestManger', 'created_at' => now(), 'updated_at' => now()]);
        $visitor = $this->user($this->otherAgency(), 'QA Visitor Asking');
        $this->actAs($visitor);

        $before = $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data');
        $this->assertFalse($before['is_join_request']);
        DB::table('agency_join_requests')->insert(['user_id' => $visitor, 'agency_id' => $this->agency, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk();
        $data = $response->json('data');

        $this->assertTrue($data['is_join_request'], 'the visitor who asked to join is told so');
        $this->assertSame(['name', 'flag'], array_keys($data['country']));
        $this->assertSame(['QA Public Admin'], array_column($data['admins'], 'name'));
        $this->assertIsArray($data['star']);
        $body = (string) $response->getContent();
        foreach ([self::AGENCY_PHONE, self::OWNER_PHONE, '7654321', '4321.5', '1234.5', 'QA Public Member'] as $private) {
            $this->assertStringNotContainsString($private, $body, "private: {$private}");
        }
        foreach (['"phone"', '"target"', '"members"', 'earning_usd'] as $key) {
            $this->assertStringNotContainsString($key, $body, "private key: {$key}");
        }
    }

    public function test_an_agency_with_no_country_answers_null(): void
    {
        $this->actAs($this->user(null, 'QA Stranger No Country'));

        $this->assertNull($this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data.country'));
    }

    private function giftLogs(int $receivers, string $when, int $firstPrice = 100): array
    {
        $ids = [];
        for ($i = 0; $i < $receivers; $i++) {
            $host = $this->user($this->agency, 'QA Star ' . $i);
            DB::table('gift_logs')->insert([
                'giftId' => 0, 'giftName' => 'QA', 'roomowner_id' => 0, 'giftPrice' => $firstPrice + $i, 'giftNum' => 1, 'sender_id' => 0, 'receiver_id' => $host,
                'receiver_obtain' => 0, 'agency_id' => $this->agency, 'created_at' => $when, 'updated_at' => $when,
            ]);
            $ids[] = $host;
        }

        return $ids;
    }

    private function queriesOfShow(): int
    {
        $n = 0;
        DB::listen(function () use (&$n) {
            $n++;
        });
        $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk();

        return $n;
    }

    /** Adam 11-29: the page read every gift log of the agency from its first day; the list shows the month, so does the page */
    public function test_the_stars_of_the_visitor_are_the_month_of_the_list_not_every_log_since_the_first_day(): void
    {
        $this->giftLogs(2, now()->subYears(2)->toDateTimeString());
        $this->actAs($this->user(null, 'QA Star Visitor'));

        $this->assertSame([], $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data.star'), 'last years receivers are not stars');
    }

    public function test_this_months_five_best_receivers_are_the_stars_best_first(): void
    {
        $this->giftLogs(7, now()->toDateTimeString());
        $this->actAs($this->user(null, 'QA Star Visitor'));

        $names = array_column($this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data.star'), 'name');

        $this->assertSame(['QA Star 6', 'QA Star 5', 'QA Star 4', 'QA Star 3', 'QA Star 2'], $names, 'five, the most gift value first');
    }

    public function test_the_queries_of_the_page_do_not_grow_with_the_gift_logs(): void
    {
        $this->actAs($this->user(null, 'QA Star Visitor'));
        $this->giftLogs(3, now()->toDateTimeString());
        $small = $this->queriesOfShow();
        $this->giftLogs(40, now()->toDateTimeString(), 1000);
        $big = $this->queriesOfShow();

        $this->assertLessThanOrEqual($small + 2, $big, "3 receivers: {$small} queries, 43: {$big}");
    }

    /** Adam 11-29, mutant that lived: a log of another month of this year, worth more, is no star of this month */
    public function test_a_log_of_another_month_of_this_year_is_no_star(): void
    {
        $other = now()->month === 1 ? now()->addMonth() : now()->subMonth();
        $this->giftLogs(1, $other->toDateTimeString(), 5000);
        $inMonth = $this->giftLogs(1, now()->toDateTimeString(), 100);
        $this->actAs($this->user(null, 'QA Star Visitor'));

        $stars = $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data.star');

        $this->assertCount(1, $stars, 'only this month: the other month\'s receiver is out although he is worth more');
        $this->assertSame($inMonth[0], (int) $stars[0]['id']);
    }

    /** Adam 11-29: a request that was answered or ran out (status 2 after 24 hours) leaves the button on; only a waiting one hides it */
    public function test_only_a_waiting_join_request_is_a_request(): void
    {
        $visitor = $this->user($this->otherAgency(), 'QA Visitor Waiting');
        $this->actAs($visitor);
        $ask = fn () => $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data.is_join_request');
        $row = (int) DB::table('agency_join_requests')->insertGetId(['user_id' => $visitor, 'agency_id' => $this->agency, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertFalse($ask(), 'a request that ran out is no request');
        DB::table('agency_join_requests')->where('id', $row)->update(['status' => 1]);
        $this->assertFalse($ask(), 'an accepted one is none either');
        DB::table('agency_join_requests')->where('id', $row)->update(['status' => 0]);
        $this->assertTrue($ask(), 'a waiting one is');
    }

    public function test_the_list_says_the_same_of_a_join_request(): void
    {
        $visitor = $this->user($this->otherAgency(), 'QA Visitor List');
        $this->actAs($visitor);
        $row = (int) DB::table('agency_join_requests')->insertGetId(['user_id' => $visitor, 'agency_id' => $this->agency, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $ask = function () {
            $agencies = $this->postJson('/api/agencies/filter?keyword=QA PUBLIC AGENCY')->assertOk()->json('data.agencies');
            foreach ($agencies as $a) {
                if ((int) $a['id'] === $this->agency) {
                    return $a['is_join_request'];
                }
            }
            $this->fail('the agency is not in the list');
        };

        $this->assertFalse($ask(), 'a request that ran out is no request in the list either');
        DB::table('agency_join_requests')->where('id', $row)->update(['status' => 0]);
        $this->assertTrue($ask());
    }

    /** Adam 11-29, mutant that lived: the join state of ANOTHER user must not show on this visitor's page */
    public function test_a_join_request_of_somebody_else_is_not_mine(): void
    {
        $first = $this->user($this->otherAgency(), 'QA Visitor One');
        $second = $this->user($this->otherAgency(), 'QA Visitor Two');
        DB::table('agency_join_requests')->insert(['user_id' => $second, 'agency_id' => $this->agency, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->actAs($first);
        $this->assertFalse($this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data.is_join_request'), 'the request is the second visitor\'s');
        $this->actAs($second);
        $this->assertTrue($this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data.is_join_request'));
    }

    /** Adam 11-29: the list read the country of each agency of its page by itself */
    public function test_the_list_loads_the_countries_in_one_query(): void
    {
        $country = (int) DB::table('countries')->insertGetId([
            'name' => 'QA Country L', 'e_name' => 'QA Country L', 'phone_code' => '998', 'language' => 'ar', 'iso' => 'QY', 'iso3' => 'QAY',
            'continent_name' => 'QA', 'e_continent_name' => 'QA', 'created_at' => now(), 'updated_at' => now(),
        ]);
        for ($i = 0; $i < 8; $i++) {
            DB::table('agencies')->insert(['type' => 1, 'owner_id' => 0, 'name' => 'QA LIST AGENCY ' . $i, 'status' => 1, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->actAs($this->user(null, 'QA List Visitor'));
        $countryReads = 0;
        DB::listen(function ($query) use (&$countryReads) {
            if (preg_match('/from `countries`/i', $query->sql)) {
                $countryReads++;
            }
        });

        $this->postJson('/api/agencies/filter?keyword=QA LIST AGENCY')->assertOk();

        $this->assertLessThanOrEqual(1, $countryReads, 'one read of the countries for the whole page, not one per agency');
    }

    private function bdUser(string $label, array $row = []): int
    {
        $user = $this->user(null, $label);
        $bd = (int) DB::table('admin_users')->insertGetId(['password' => bcrypt(uniqid()), 'name' => $label, 'type' => 'bd', 'app_id' => (string) $user, 'created_at' => now(), 'updated_at' => now()] + $row);
        $this->bdRows[$user] = $bd;

        return $user;
    }

    /** owner 11-20: the BD of this agency, exactly, reads the full page (its target included) like its members and managers do */
    public function test_the_bd_of_the_agency_gets_the_full_page_and_another_bd_gets_the_public_one(): void
    {
        $mine = $this->bdUser('QA Public BD Mine');
        DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $this->bdRows[$mine]]);
        $other = $this->bdUser('QA Public BD Other');

        $this->actAs($mine);
        $full = $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data');
        foreach (['phone', 'target', 'admins', 'heroes', 'star'] as $key) {
            $this->assertArrayHasKey($key, $full, "his agency's page keeps {$key}");
        }
        $this->actAs($this->owner);
        $this->assertSame($this->getJson("/api/agencies/show?id={$this->agency}")->json('data.target'), $full['target'], 'the month target is the one the owner reads, not the zero of a visitor');

        $this->actAs($other);
        $public = $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk();
        $this->assertArrayNotHasKey('phone', $public->json('data'));
        $this->assertStringNotContainsString(self::AGENCY_PHONE, (string) $public->getContent());
        $this->assertStringNotContainsString('7654321', (string) $public->getContent());
    }

    public function test_a_suspended_bd_and_a_deleted_bd_row_are_visitors_here_too(): void
    {
        $suspended = $this->bdUser('QA Public BD Suspended', ['earnings_transfer_enabled' => 1]);
        DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $this->bdRows[$suspended]]);
        $this->actAs($suspended);
        $this->assertArrayNotHasKey('phone', $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data'));

        $gone = $this->bdUser('QA Public BD Deleted', ['deleted_at' => now()]);
        DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $this->bdRows[$gone]]);
        $this->actAs($gone);
        $this->assertArrayNotHasKey('phone', $this->getJson("/api/agencies/show?id={$this->agency}")->assertOk()->json('data'));
    }

    public function test_an_agency_that_is_not_there_is_an_error_not_an_empty_page(): void
    {
        $this->actAs($this->user(null, 'QA Stranger'));

        $this->getJson('/api/agencies/show?id=99999999')->assertStatus(400)->assertJsonPath('success', false);
    }

    /** the other screens stay closed: only the page itself became public */
    public function test_the_private_screens_stay_closed_to_a_visitor(): void
    {
        $this->actAs($this->user(null, 'QA Stranger'));

        foreach (["/api/agencies/details/{$this->agency}", "/api/agencies/heroes/{$this->agency}", "/api/agencies/history/{$this->agency}"] as $uri) {
            $this->getJson($uri)->assertStatus(403);
        }
    }

    private function otherAgency(): int
    {
        return (int) DB::table('agencies')->insertGetId(['type' => 1, 'owner_id' => 0, 'name' => 'QA OTHER AGENCY', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
}
