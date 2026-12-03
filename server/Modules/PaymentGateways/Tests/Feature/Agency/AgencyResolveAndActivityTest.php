<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Tests\Support\ChargeAgencyFixtures;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The ID field of the transfer screen (a person's UID, a charging agency's number, or the agent himself) and the home of the agency (the figures of a period and
 * the latest movements). A person is found by his UID only; the answer carries a name, a picture and a kind, nothing else; the reads are a fixed number of queries.
 */
final class AgencyResolveAndActivityTest extends RegressionTestCase
{
    use ChargeAgencyFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    public function test_a_person_is_found_by_his_uid_and_never_by_the_internal_id(): void
    {
        [$agent] = $this->agencyOwner();
        $byUid = $this->makeUser();
        DB::table('users')->where('id', $byUid->id)->update(['uid' => '7000123']);
        $byId = $this->makeUser();
        DB::table('users')->where('id', $byId->id)->update(['uid' => '555' . random_int(1000, 9999)]);

        $found = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=7000123')->assertOk()->json('data');
        $this->assertSame('user', $found['kind']);
        $this->assertSame((string) $byUid->id, $found['matches'][0]['ref']);

        // the internal id of the other person typed as if it were a UID answers nothing, whoever owns that number as a UID
        $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . $byId->id)->assertStatus(404);
    }

    public function test_a_uid_that_equals_another_persons_internal_id_finds_only_the_uid_owner(): void
    {
        [$agent] = $this->agencyOwner();
        $a = $this->makeUser(['uid' => '9990001']);
        $b = $this->makeUser(['uid' => (string) ($a->id + 5000000)]);
        DB::table('users')->where('id', $b->id)->update(['uid' => (string) $a->id]);

        $found = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . $a->id)->assertOk()->json('data');

        $this->assertSame((string) $b->id, $found['matches'][0]['ref'], 'the UID owner, not the person whose internal id is that number');
        $this->assertCount(1, $found['matches']);
    }

    public function test_the_agents_own_uid_is_self_and_the_answer_leaks_nothing_else(): void
    {
        [$agent] = $this->agencyOwner();
        DB::table('users')->where('id', $agent->id)->update(['uid' => '8000777']);

        $found = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=8000777')->assertOk();

        $this->assertSame('self', $found->json('data.kind'));
        $this->assertSame(['kind', 'name', 'image', 'ref', 'uid'], array_keys($found->json('data.matches.0')), 'the UID is the one the agent typed, shown on the card');
        $this->assertStringNotContainsString('@', $found->getContent());
        $this->assertStringNotContainsString('coin', $found->getContent());
    }

    public function test_a_charging_agency_is_found_by_its_number_and_both_are_returned_when_both_match(): void
    {
        [$agent] = $this->agencyOwner();
        [, $otherAgencyId] = $this->agencyOwner(0);
        $twin = $this->makeUser();
        DB::table('users')->where('id', $twin->id)->update(['uid' => (string) $otherAgencyId]);

        $found = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . $otherAgencyId)->assertOk()->json('data');

        $this->assertSame('many', $found['kind']);
        $this->assertEqualsCanonicalizing(['user', 'agency'], array_column($found['matches'], 'kind'));
    }

    public function test_the_agents_own_agency_a_host_agency_and_a_deleted_one_are_not_found(): void
    {
        [$agent, $own] = $this->agencyOwner();
        $host = DB::table('agencies')->insertGetId(['name' => 'H', 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        [, $gone] = $this->agencyOwner(0, ['deleted_at' => now()]);

        foreach ([$own, $host, $gone] as $id) {
            $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . $id)->assertStatus(404);
        }
    }

    public function test_the_transfer_door_refuses_the_agents_own_agency_whatever_the_resolve_said_and_writes_nothing(): void
    {
        [$agent, $own] = $this->agencyOwner(10);

        $res = $this->actingToken($agent)->postJson('/api/agencies/charge-agency', ['type' => 'agency', 'id' => $own, 'amount' => 1], ['Idempotency-Key' => 'self-' . uniqid()]);

        $this->assertGreaterThanOrEqual(400, $res->getStatusCode(), 'a transfer to the own agency was accepted');
        $this->assertSame(0, DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $own)->count());
        $this->assertSame(10, (int) DB::table('agencies')->where('id', $own)->value('coins'));
    }

    public function test_odd_input_is_one_not_found(): void
    {
        [$agent] = $this->agencyOwner();

        foreach (['', "1'; DROP TABLE users;--", str_repeat('1', 40), '12 34', '%25'] as $q) {
            $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . urlencode($q))->assertStatus(404);
        }
    }

    public function test_the_stats_of_the_day_count_what_the_agency_did(): void
    {
        [$agent, $agencyId] = $this->agencyOwner(1000);
        $other = $this->makeUser();
        DB::table('charges')->insert([
            ['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => $other->id, 'user_type' => 'user', 'amount' => 300, 'amount_type' => 2, 'usd' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => $other->id, 'user_type' => 'user', 'amount' => 200, 'amount_type' => 2, 'usd' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => $other->id, 'user_type' => 'user', 'amount' => 999, 'amount_type' => 2, 'usd' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()],
            ['charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $agencyId, 'user_type' => 'agency', 'amount' => 5000, 'amount_type' => 1, 'usd' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $s = $this->actingToken($agent)->getJson('/api/agencies/stats?period=day')->assertOk()->json('data');

        $this->assertSame(['count' => 2, 'coins' => '500'], $s['transfers']);
        $this->assertSame(['count' => 1, 'coins' => '5000'], $s['topups_in']);
        $this->actingToken($agent)->getJson('/api/agencies/stats?period=year')->assertStatus(422);
    }

    public function test_the_series_of_the_chart_puts_each_transfer_in_its_slice_of_the_period(): void
    {
        [$agent, $agencyId] = $this->agencyOwner(1000);
        $other = $this->makeUser();
        $row = fn (int $coins, $at) => ['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => $other->id, 'user_type' => 'user', 'amount' => $coins, 'amount_type' => 2, 'usd' => 0, 'created_at' => $at, 'updated_at' => $at];
        $sunday = now()->startOfWeek(\Carbon\Carbon::SUNDAY);
        DB::table('charges')->insert([$row(100, $sunday->copy()->setTime(10, 0)), $row(50, $sunday->copy()->setTime(18, 0)), $row(7, $sunday->copy()->addDays(2)->setTime(9, 0))]);

        $week = $this->actingToken($agent)->getJson('/api/agencies/stats?period=week')->assertOk()->json('data.series');
        $this->assertCount(7, $week);
        $this->assertSame('150', $week[0], 'Sunday holds both of its transfers');
        $this->assertSame('7', $week[2]);
        $this->assertSame('0', $week[1]);

        $this->assertCount(4, $this->actingToken($agent)->getJson('/api/agencies/stats?period=day')->json('data.series'));
        $this->assertCount(10, $this->actingToken($agent)->getJson('/api/agencies/stats?period=month')->json('data.series'));
    }

    public function test_the_week_of_the_home_starts_on_sunday_and_not_on_monday(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-28 12:00:00', config('app.timezone'))); // a Saturday: its week began on Sunday 11-22
        [$agent, $agencyId] = $this->agencyOwner(1000);
        $other = $this->makeUser();
        $row = fn (int $coins, string $at) => ['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => $other->id, 'user_type' => 'user', 'amount' => $coins, 'amount_type' => 2, 'usd' => 0, 'created_at' => $at, 'updated_at' => $at];
        DB::table('charges')->insert([$row(100, '2026-11-22 10:00:00'), $row(7, '2026-11-23 10:00:00'), $row(900, '2026-11-21 23:00:00')]);

        $data = $this->actingToken($agent)->getJson('/api/agencies/stats?period=week')->assertOk()->json('data');

        $this->assertSame('107', $data['transfers']['coins'], 'Sunday 11-22 is inside the week, Saturday 11-21 is the week before');
        $this->assertSame('100', $data['series'][0], 'the first slice of the chart is the Sunday');
        $this->assertSame('7', $data['series'][1]);
    }

    public function test_the_activity_pages_by_cursor_and_filters_by_type_and_status(): void
    {
        [$agent, $agencyId] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        for ($i = 0; $i < 25; $i++) {
            AgencyTopupRequest::create(['agency_id' => $agencyId, 'requester_id' => $agent->id, 'gateway_id' => $coin->payment_gateway_id, 'coin_id' => $coin->id, 'coins' => 10, 'usd' => 1, 'usd_due' => 1,
                'receipt_path' => 'agency-topup/r' . $i . '.png', 'status' => $i % 5 === 0 ? 'rejected' : 'pending', 'created_at' => now()->subMinutes(100 - $i), 'updated_at' => now()]);
        }

        $first = $this->actingToken($agent)->getJson('/api/agencies/activity?type=topup')->assertOk()->json('data');
        $this->assertCount(20, $first['items']);
        $this->assertNotNull($first['next']);
        $second = $this->actingToken($agent)->getJson('/api/agencies/activity?type=topup&cursor=' . $first['next'])->assertOk()->json('data');
        $this->assertCount(5, $second['items']);
        $this->assertNull($second['next']);
        $this->assertCount(25, array_unique(array_merge(array_column($first['items'], 'id'), array_column($second['items'], 'id'))), 'no row twice, none lost');

        $rejected = $this->actingToken($agent)->getJson('/api/agencies/activity?type=topup&status=rejected')->assertOk()->json('data.items');
        $this->assertCount(5, $rejected);
        $this->actingToken($agent)->getJson('/api/agencies/activity?type=sell')->assertStatus(422);
    }

    public function test_the_activity_reads_a_fixed_number_of_queries(): void
    {
        [$agent, $agencyId] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        // each batch is stamped on its own seconds (a transfer and a top-up share a second), so a page of 20 holds 10 of each kind, whatever the batch
        $add = function (int $from, int $to, int $base) use ($agent, $agencyId, $coin): void {
            for ($i = $from; $i < $to; $i++) {
                $at = now()->subSeconds($base - $i);
                $other = $this->makeUser();
                DB::table('charges')->insert(['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => $other->id, 'user_type' => 'user', 'amount' => 10, 'amount_type' => 2, 'usd' => 0, 'created_at' => $at, 'updated_at' => $at]);
                AgencyTopupRequest::create(['agency_id' => $agencyId, 'requester_id' => $agent->id, 'gateway_id' => $coin->payment_gateway_id, 'coin_id' => $coin->id, 'coins' => 10, 'usd' => 1, 'usd_due' => 1,
                    'receipt_path' => 'agency-topup/q' . $i . '.png', 'status' => 'pending', 'created_at' => $at, 'updated_at' => $at]);
            }
        };
        $count = function () use ($agent): int {
            $request = $this->actingToken($agent);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $page = $request->getJson('/api/agencies/activity')->assertOk()->json('data.items');
            $kinds = array_count_values(array_column($page, 'kind'));

            return count(DB::getQueryLog()) * 1000 + ($kinds['topup'] ?? 0) * 10 + ($kinds['transfer'] ?? 0);
        };

        $add(0, 25, 1000);
        $count(); // the first request of a run builds its caches: it is not the number to compare
        $few = $count();
        $add(25, 75, 100);
        $many = $count();

        // the same 10 + 10 on the page, a bigger table behind it: the same number of queries
        $this->assertSame(intdiv($few, 1000), intdiv($many, 1000), 'the number of queries does not grow with the rows');
        $this->assertSame($few % 1000, $many % 1000, 'both pages hold the same mix');
        $this->assertSame(110, $few % 1000, 'a page of 20 holds 10 top-ups and 10 transfers');
    }
}
