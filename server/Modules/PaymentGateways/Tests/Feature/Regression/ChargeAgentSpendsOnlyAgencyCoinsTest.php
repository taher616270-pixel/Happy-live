<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Tests\Support\ChargeAgencyFixtures;
use Modules\Wallet\Support\Recharge\RechargeCommission;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * MONEY. Owner 2026-11-21 (he tried it on Tego as a charge agent): "I charge from the charge agency". A wallet spends its own balance only: the charge agent who
 * sends coins to himself, or to anyone, from his agency spends the AGENCY's coins, never his dollars as a host (user_target_earnings) and never his own coins.
 * Both doors are one execution: the transfer of the agency (POST agencies/charge-agency, type user) and the old door the apps in the stores still call
 * (POST agencies/charge_co_for_users), which used to cut the agent's personal coins. The commission and the charge level are those of a sale of the agency,
 * the agent himself included, the row names the agency as the payer and the agent as the one who pressed, and the same switches refuse both doors.
 */
final class ChargeAgentSpendsOnlyAgencyCoinsTest extends RegressionTestCase
{
    use ChargeAgencyFixtures;

    /** @var list<array{0:string,1:int,2:int,3:string}> */
    public static array $commission = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Http::fake();
        Queue::fake();
        $this->setting('stop_charge', '0');
        $this->setting('charge_agent_to_user', '1');
        self::$commission = [];
        $this->app->instance(RechargeCommission::class, new class implements RechargeCommission {
            public function book(int $userId, int|float|string $amount, int $chargeId = 0, string $source = ''): void
            {
                ChargeAgentSpendsOnlyAgencyCoinsTest::$commission[] = ['book', $userId, (int) $amount, $source];
            }

            public function dispatchForCharge(int $userId, int|float|string $amount, int $chargeId, string $source = ''): void
            {
                ChargeAgentSpendsOnlyAgencyCoinsTest::$commission[] = ['dispatch', $userId, (int) $amount, $source];
            }
        });
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        foreach (['all_settings', $key, 'settings.' . $key] as $cached) {
            Cache::forget($cached);
        }
    }

    /** @return array{0: User, 1: int} an agent whose agency holds $agencyCoins, with $ownCoins of his own and dollars as a host */
    private function agent(int $agencyCoins, int $ownCoins = 50): array
    {
        [$agent, $agencyId] = $this->agencyOwner($agencyCoins);
        DB::table('users')->where('id', $agent->id)->update(['coin_balance' => $ownCoins, 'earnings_transfer_enabled' => 0, 'total_charge_coins' => 0]);
        if (Schema::hasTable('user_target_earnings')) {
            DB::table('user_target_earnings')->insert([
                'user_id' => $agent->id, 'user_agency_id' => 0, 'earning_usd' => 250, 'agency_earning_usd' => 0, 'cut_amount' => 0, 'hours' => '0/0', 'days' => '0/0',
                'month' => (int) now()->format('n'), 'year' => (int) now()->format('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [$agent->fresh(), $agencyId];
    }

    /** @return array<int, string> every earnings row of the user, as it stands (the host dollars must not move) */
    private function hostDollars(int $userId): array
    {
        if (! Schema::hasTable('user_target_earnings')) {
            return [];
        }

        return DB::table('user_target_earnings')->where('user_id', $userId)->orderBy('id')->get()->map(fn ($r) => json_encode([$r->earning_usd, $r->cut_amount, $r->is_paid]))->all();
    }

    private function coins(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function agencyCoins(int $agencyId): int
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('coins');
    }

    private function chargeLevel(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('total_charge_coins');
    }

    /** the two doors, as the apps call them */
    public static function doors(): array
    {
        return [
            'the transfer of the agency (charge-agency)' => ['new'],
            'the old door of the stores (charge_co_for_users)' => ['old'],
        ];
    }

    private function send(string $door, User $agent, int $to, int $coins): \Illuminate\Testing\TestResponse
    {
        return $door === 'new'
            ? $this->actingToken($agent)->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => (string) $to, 'amount' => (string) $coins])
            : $this->actingToken($agent)->postJson('/api/agencies/charge_co_for_users', ['to_user_id' => (string) $to, 'amount' => (string) $coins]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('doors')]
    public function test_to_himself_the_agency_coins_are_cut_and_his_host_dollars_and_own_coins_are_not(string $door): void
    {
        [$agent, $agencyId] = $this->agent(1000, 50);
        $dollars = $this->hostDollars((int) $agent->id);

        $answer = $this->send($door, $agent, (int) $agent->id, 300);

        $this->assertTrue((bool) $answer->json('success'), (string) $answer->getContent());
        $this->assertSame(700, $this->agencyCoins($agencyId), 'the agency coins pay');
        $this->assertSame(350, $this->coins((int) $agent->id), 'his own coins get them, nothing of his own is cut');
        $this->assertSame($dollars, $this->hostDollars((int) $agent->id), 'his host dollars are not touched');
        $row = DB::table('charges')->where('charger_type', 'agency')->where('user_id', $agent->id)->where('user_type', 'user')->sole();
        $this->assertSame($agencyId, (int) $row->charger_id, 'the agency is the payer of the row');
        $this->assertSame((int) $agent->id, (int) $row->action_user_id, 'the agent is the one who pressed');
        $this->assertSame(300, (int) $row->amount);
        if ($door === 'old') {
            $this->assertSame('350', $answer->json('data.coins'), 'the answer keeps its key: his own coins now');
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('doors')]
    public function test_to_himself_the_commission_and_the_charge_level_are_those_of_anyone_buying_from_the_agency(string $door): void
    {
        [$agent] = $this->agent(1000);
        $other = $this->makeUser(['coin_balance' => 0, 'total_charge_coins' => 0]);

        $this->send($door, $agent, (int) $agent->id, 300)->assertOk();
        $this->send($door, $agent, (int) $other->id, 200)->assertOk();

        $this->assertSame([
            ['book', (int) $agent->id, 300, RechargeCommission::SOURCE_AGENCY_SALE],
            ['book', (int) $other->id, 200, RechargeCommission::SOURCE_AGENCY_SALE],
        ], self::$commission, 'one commission per transfer, a sale of the agency, himself like anyone');
        $this->assertSame(300, $this->chargeLevel((int) $agent->id), 'his charge level counts what he got');
        $this->assertSame(200, $this->chargeLevel((int) $other->id));
    }

    public function test_the_old_door_to_another_person_cuts_the_agency_and_leaves_the_agents_own_coins(): void
    {
        [$agent, $agencyId] = $this->agent(1000, 50);
        $other = $this->makeUser(['coin_balance' => 0]);

        $this->send('old', $agent, (int) $other->id, 300)->assertOk()->assertJsonPath('success', true);

        $this->assertSame(700, $this->agencyCoins($agencyId));
        $this->assertSame(50, $this->coins((int) $agent->id), 'his own coins are not the agency\'s');
        $this->assertSame(300, $this->coins((int) $other->id));
        $this->assertSame(1, DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $agencyId)->where('user_id', $other->id)->where('action_user_id', $agent->id)->count());
    }

    public function test_the_old_door_cannot_spend_more_than_the_agency_holds_even_when_his_own_coins_could(): void
    {
        [$agent, $agencyId] = $this->agent(100, 100000);
        $other = $this->makeUser(['coin_balance' => 0]);
        $rows = DB::table('charges')->count();

        $answer = $this->send('old', $agent, (int) $other->id, 101);

        $this->assertFalse((bool) $answer->json('success'), (string) $answer->getContent());
        $this->assertSame(100, $this->agencyCoins($agencyId));
        $this->assertSame(100000, $this->coins((int) $agent->id));
        $this->assertSame(0, $this->coins((int) $other->id));
        $this->assertSame($rows, DB::table('charges')->count());
        $this->assertSame([], self::$commission);
    }

    /** @return array<string, array{0: string, 1: string, 2: int}> */
    public static function closedSwitches(): array
    {
        return [
            'stop_charge, old door' => ['old', 'stop_charge', 404],
            'stop_charge, new door' => ['new', 'stop_charge', 404],
            'agent to user closed, old door' => ['old', 'charge_agent_to_user', 403],
            'agent to user closed, new door' => ['new', 'charge_agent_to_user', 403],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('closedSwitches')]
    public function test_the_same_switches_refuse_both_doors_and_nothing_moves(string $door, string $switch, int $status): void
    {
        [$agent, $agencyId] = $this->agent(1000);
        $other = $this->makeUser(['coin_balance' => 0]);
        $this->setting($switch, $switch === 'stop_charge' ? '1' : '0');
        $rows = DB::table('charges')->count();

        $answer = $this->send($door, $agent, (int) $other->id, 300);

        $answer->assertStatus($status);
        $this->assertSame(1000, $this->agencyCoins($agencyId));
        $this->assertSame(0, $this->coins((int) $other->id));
        $this->assertSame($rows, DB::table('charges')->count());
    }

    /** youssef Y1: a stranger who owns no agency names another agency's id in every field a door could read: nothing moves, no row */
    #[\PHPUnit\Framework\Attributes\DataProvider('doors')]
    public function test_a_stranger_naming_an_agency_in_the_body_spends_nothing(string $door): void
    {
        [, $agencyId] = $this->agent(1000);
        $stranger = $this->makeUser(['coin_balance' => 0]);
        $rows = DB::table('charges')->count();
        $named = ['agency_id' => (string) $agencyId, 'from_agency_id' => (string) $agencyId, 'charger_id' => (string) $agencyId];

        $answer = $door === 'new'
            ? $this->actingToken($stranger)->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => (string) $stranger->id, 'amount' => '300'] + $named)
            : $this->actingToken($stranger)->postJson('/api/agencies/charge_co_for_users', ['to_user_id' => (string) $stranger->id, 'amount' => '300'] + $named);

        $this->assertFalse((bool) $answer->json('success'), (string) $answer->getContent());
        $this->assertSame(1000, $this->agencyCoins($agencyId));
        $this->assertSame(0, $this->coins((int) $stranger->id));
        $this->assertSame($rows, DB::table('charges')->count());
    }

    /** youssef Y3: the owner of an EMPTY agency names a rich agency's id: his own agency is the payer, the rich one is untouched */
    #[\PHPUnit\Framework\Attributes\DataProvider('doors')]
    public function test_an_owner_naming_a_richer_agency_spends_only_his_own(string $door): void
    {
        [, $rich] = $this->agent(1000);
        [$poorOwner, $poor] = $this->agent(0, 0);
        $named = ['agency_id' => (string) $rich];

        $answer = $door === 'new'
            ? $this->actingToken($poorOwner)->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => (string) $poorOwner->id, 'amount' => '300'] + $named)
            : $this->actingToken($poorOwner)->postJson('/api/agencies/charge_co_for_users', ['to_user_id' => (string) $poorOwner->id, 'amount' => '300'] + $named);

        $this->assertFalse((bool) $answer->json('success'), (string) $answer->getContent());
        $this->assertSame(1000, $this->agencyCoins($rich), 'the rich agency is untouched');
        $this->assertSame(0, $this->agencyCoins($poor));
        $this->assertSame(0, $this->coins((int) $poorOwner->id));
    }

    public function test_the_old_door_of_a_frozen_agency_moves_nothing(): void
    {
        [$agent, $agencyId] = $this->agent(1000);
        DB::table('agencies')->where('id', $agencyId)->update(['is_frozen' => 1]);
        $other = $this->makeUser(['coin_balance' => 0]);

        $answer = $this->send('old', $agent, (int) $other->id, 300);

        $this->assertFalse((bool) $answer->json('success'));
        $this->assertSame(1000, $this->agencyCoins($agencyId));
        $this->assertSame(0, $this->coins((int) $other->id));
    }
}
