<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Tests\Support\ChargeAgencyFixtures;
use Modules\SpecialId\Entities\SpecialIdNumber;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-27 (tracker 94, Ashraf's complaint): the charging agent types a special id on the transfer screen and finds the person: the one he wears, and
 * the one he changed away from while he still holds it. An ended number and one never worn find nobody, and the internal id of a person never answers.
 */
final class AgencyResolveFindsSpecialIdTest extends RegressionTestCase
{
    use ChargeAgencyFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function number(string $value, int $holder, ?int $startedAt, ?int $endsAt): SpecialIdNumber
    {
        return SpecialIdNumber::create([
            'value' => $value, 'price' => 1, 'days' => 30, 'enable' => 1, 'for_sale' => 1,
            'holder_user_id' => $holder, 'source' => 'buy', 'received_at' => now(), 'started_at' => $startedAt, 'ends_at' => $endsAt,
        ]);
    }

    private function history(int $userId, int $wareId, int $status): void
    {
        DB::table('special_id_histories')->insert(['user_id' => $userId, 'ware_id' => $wareId, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function wear(User $user, string $value): void
    {
        $n = $this->number($value, $user->id, time() - 86400, time() + 86400);
        $this->history($user->id, $n->id, 1);
        DB::table('user_special_ids')->insert(['user_id' => $user->id, 'ware_id' => $n->id, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<string> the refs the screen answers for $q, [] on a miss */
    private function refs(User $agent, string $q): array
    {
        $res = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . urlencode($q));
        if ($res->getStatusCode() === 404) {
            return [];
        }

        return array_column($res->assertOk()->json('data.matches'), 'ref');
    }

    public function test_the_agent_finds_a_person_by_the_special_id_he_wears_with_name_and_picture(): void
    {
        [$agent] = $this->agencyOwner();
        $user = $this->makeUser(['name' => 'Wearer One']);
        $value = 'AWR' . random_int(10000, 99999);
        $this->wear($user, $value);

        $found = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . $value)->assertOk()->json('data');

        $this->assertSame('user', $found['kind']);
        $this->assertSame([(string) $user->id], array_column($found['matches'], 'ref'));
        $this->assertSame('Wearer One', $found['matches'][0]['name']);
        $this->assertArrayHasKey('image', $found['matches'][0]);
        $this->assertSame([(string) $user->id], $this->refs($agent, strtolower($value)), 'typed in lower case');
    }

    public function test_the_agent_finds_a_person_by_the_special_id_he_changed_away_from(): void
    {
        [$agent] = $this->agencyOwner();
        $user = $this->makeUser();
        $old = 'ACO' . random_int(10000, 99999);
        $new = 'ACN' . random_int(10000, 99999);
        $a = $this->number($old, $user->id, time() - 5 * 86400, time() + 86400);
        $this->history($user->id, $a->id, 0);
        $this->wear($user, $new);

        $this->assertSame([(string) $user->id], $this->refs($agent, $old));
        $this->assertSame([(string) $user->id], $this->refs($agent, $new));
    }

    public function test_an_ended_number_and_one_never_worn_find_nobody(): void
    {
        [$agent] = $this->agencyOwner();
        $user = $this->makeUser();
        $ended = 'AEN' . random_int(10000, 99999);
        $waiting = 'AWT' . random_int(10000, 99999);
        $e = $this->number($ended, $user->id, time() - 90000, time() - 3600);
        $this->history($user->id, $e->id, 0);
        $this->number($waiting, $user->id, null, null);

        $this->assertSame([], $this->refs($agent, $ended));
        $this->assertSame([], $this->refs($agent, $waiting));
    }

    public function test_a_special_id_equal_to_another_persons_uid_names_its_holder_only_worn_or_changed_away_from(): void
    {
        [$agent] = $this->agencyOwner();
        $holder = $this->makeUser();
        $other = $this->makeUser();
        $changed = 'ACF' . random_int(10000, 99999);
        $n = $this->number($changed, $holder->id, time() - 5 * 86400, time() + 86400);
        $this->history($holder->id, $n->id, 0); // changed away from, still held
        DB::table('users')->where('id', $other->id)->update(['uid' => $changed]);

        $found = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . $changed)->assertOk()->json('data');
        $this->assertSame('user', $found['kind']);
        $this->assertSame([(string) $holder->id], array_column($found['matches'], 'ref'), 'the holder, never the owner of the same-valued uid');

        $worn = 'ACW' . random_int(10000, 99999);
        $wearer = $this->makeUser();
        $third = $this->makeUser();
        $this->wear($wearer, $worn);
        DB::table('users')->where('id', $third->id)->update(['uid' => $worn]);
        $this->assertSame([(string) $wearer->id], $this->refs($agent, $worn), 'the wearer, never the owner of the same-valued uid');
    }

    public function test_a_special_id_equal_to_an_agency_number_returns_both_for_the_agent_to_choose(): void
    {
        [$agent] = $this->agencyOwner();
        [, $agencyId] = $this->agencyOwner(0);
        $wearer = $this->makeUser();
        $this->wear($wearer, (string) $agencyId);

        $found = $this->actingToken($agent)->getJson('/api/agencies/resolve?q=' . $agencyId)->assertOk()->json('data');

        $this->assertSame('many', $found['kind']);
        $this->assertEqualsCanonicalizing(['user', 'agency'], array_column($found['matches'], 'kind'));
    }

    public function test_the_internal_id_of_a_person_never_answers_even_when_special_ids_exist(): void
    {
        [$agent] = $this->agencyOwner();
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['uid' => 'U' . random_int(1000000, 9999999)]);

        $this->assertSame([], $this->refs($agent, (string) $user->id));
    }
}
