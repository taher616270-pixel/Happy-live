<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Http\Controllers\Api\CoinController;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\PaymentGateways\Services\ChargeRepoService;

/**
 * The `type` of the charge doors is a string, user or agency, exactly. An array used as a key answered 500 (charge_dollar_for_owner, charge_to), and on
 * charge_from_agency_to_another JSON true matched `== 'user'` in the pre-check and the first case of a loose switch, so an agency moved coins to another
 * agency past a closed charge_agent_to_agent switch (Youssef P1).
 */
final class ChargeTypeMustBeAStringTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('host_agency', 1);
        DB::table('settings')->updateOrInsert(['key' => 'stop_charge'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('all_settings');
    }

    protected function tearDown(): void
    {
        DB::table('settings')->whereIn('key', ['stop_charge', 'charge_agent_to_agent', 'charge_agent_to_user'])->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function hitCharge(string $method, mixed $type): int
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        $request = Request::create('/', 'POST', ['type' => $type, 'id' => $user->id, 'to_id' => $user->id, 'amount' => 1, 'usd' => '1']);
        $request->setUserResolver(fn () => $user);

        return app(ChargeController::class)->{$method}($request)->getStatusCode();
    }

    public static function badTypes(): array
    {
        return [
            'array' => [['x']],
            'nested array' => [['a' => ['b']]],
            'unknown string' => ['bd'],
        ];
    }

    /** @dataProvider badTypes */
    public function test_charge_dollar_for_owner_refuses_a_bad_type_with_422(mixed $type): void
    {
        $this->assertSame(422, $this->hitCharge('ChargeDollarForOwner', $type));
    }

    /** @dataProvider badTypes */
    public function test_charge_to_refuses_a_bad_type_with_422(mixed $type): void
    {
        $this->assertSame(422, $this->hitCharge('chargeTo', $type));
    }

    private function branchController(): ChargeController
    {
        return new class (app(ChargeRepoService::class)) extends ChargeController {
            public function ChargeDollarForOwner_to_users(Request $request)
            {
                return new JsonResponse(['branch' => 'owner-user']);
            }

            public function ChargeDollarForOwner_to_agency(Request $request)
            {
                return new JsonResponse(['branch' => 'owner-agency']);
            }

            public function chargeToUser(Request $request)
            {
                return new JsonResponse(['branch' => 'to-user']);
            }

            public function chargeToAgency(Request $request)
            {
                return new JsonResponse(['branch' => 'to-agency']);
            }
        };
    }

    private function branch(string $method, array $input): string
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        $request = Request::create('/', 'POST', $input);
        $request->setUserResolver(fn () => $user);

        return (string) $this->branchController()->{$method}($request)->getData(true)['branch'];
    }

    public function test_no_type_goes_to_the_user_branch_of_the_owner_charge_and_the_agency_branch_of_charge_to(): void
    {
        $this->assertSame('owner-user', $this->branch('ChargeDollarForOwner', []));
        $this->assertSame('to-agency', $this->branch('chargeTo', []));
    }

    public function test_a_named_type_goes_to_its_own_branch(): void
    {
        $this->assertSame('owner-agency', $this->branch('ChargeDollarForOwner', ['type' => 'agency']));
        $this->assertSame('owner-user', $this->branch('ChargeDollarForOwner', ['type' => 'user']));
        $this->assertSame('to-user', $this->branch('chargeTo', ['type' => 'user']));
        $this->assertSame('to-agency', $this->branch('chargeTo', ['type' => 'agency']));
    }

    /** @return array{0:int,1:int,2:int} status, the target agency coins, the sender agency coins (the agent-to-agent switch closed, agent-to-user open) */
    private function agencyToAgency(mixed $type): array
    {
        Cache::flush();
        Cache::put('host_agency', 1);
        foreach (['stop_charge' => '0', 'charge_agent_to_agent' => '0', 'charge_agent_to_user' => '1'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::forget('all_settings');
        $a = $this->makeUser(['coin_balance' => 0]);
        $b = $this->makeUser(['coin_balance' => 0]);
        $x = $this->insertAgency(['app_owner_id' => $a->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $y = $this->insertAgency(['app_owner_id' => $b->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        if (! User::find($y)) {
            $this->makeUser(['id' => $y, 'coin_balance' => 0]);
        }
        $request = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['type' => $type, 'id' => $y, 'amount' => 5]));
        $request->setUserResolver(fn () => $a);
        $status = app(ChargeController::class)->chargeFromAgencyToAnother($request)->getStatusCode();

        return [$status, (int) DB::table('agencies')->where('id', $y)->value('coins'), (int) DB::table('agencies')->where('id', $x)->value('coins')];
    }

    public static function notTheStringAgency(): array
    {
        return ['true' => [true], 'one' => [1], 'string one' => ['1'], 'array' => [['agency']], 'unknown' => ['bd']];
    }

    /** @dataProvider notTheStringAgency */
    public function test_agency_to_another_with_a_non_string_type_moves_nothing_and_answers_422(mixed $type): void
    {
        [$status, $targetCoins, $senderCoins] = $this->agencyToAgency($type);

        $this->assertSame(422, $status);
        $this->assertSame(0, $targetCoins, 'the target agency got coins past the closed agent-to-agent switch');
        $this->assertSame(1000, $senderCoins);
    }

    public function test_agency_to_another_with_the_agency_type_is_refused_by_the_closed_switch(): void
    {
        [$status, $targetCoins, $senderCoins] = $this->agencyToAgency('agency');

        $this->assertSame(403, $status);
        $this->assertSame(0, $targetCoins);
        $this->assertSame(1000, $senderCoins);
    }

    public function test_the_service_itself_refuses_a_loose_type(): void
    {
        $a = $this->makeUser(['coin_balance' => 0]);
        $x = $this->insertAgency(['app_owner_id' => $a->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $y = $this->insertAgency(['app_owner_id' => $this->makeUser(['coin_balance' => 0])->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $refused = false;
        try {
            app(ChargeRepoService::class)->chargeAgencyToAnother($a, new Request(['type' => true, 'id' => $y, 'amount' => 5]));
        } catch (\Exception) {
            $refused = true;
        }

        $this->assertTrue($refused, 'a loose type went through the service');
        $this->assertSame(1000, (int) DB::table('agencies')->where('id', $x)->value('coins'));
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $y)->value('coins'));
    }

    public function test_payment_coin_refuses_an_array_or_unknown_type_and_keeps_the_defaults(): void
    {
        $call = fn (array $q): int => app(CoinController::class)->paymentCoin(Request::create('/', 'GET', $q))->getStatusCode();

        $this->assertSame(422, $call(['type' => ['x']]));
        $this->assertSame(422, $call(['type' => 'bd']));
        $this->assertSame(200, $call([]));
        $this->assertSame(200, $call(['type' => 'user']));
        $this->assertSame(200, $call(['type' => 'shipping']));
    }

    /** @dataProvider badTypes */
    public function test_the_controller_guard_alone_refuses_a_bad_type_before_the_service_is_called(mixed $type): void
    {
        $service = \Mockery::mock(ChargeRepoService::class);
        $service->shouldNotReceive('chargeAgencyToAnother');
        $user = $this->makeUser(['coin_balance' => 0]);
        $request = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['type' => $type, 'id' => $user->id, 'amount' => 5]));
        $request->setUserResolver(fn () => $user);

        $response = (new ChargeController($service))->chargeFromAgencyToAnother($request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('Type Not Found', $response->getData(true)['message'] ?? null);
    }

    public function test_the_charge_picker_answers_400_not_500_for_an_array_type_or_an_array_search_key(): void
    {
        $call = fn (array $q): int => app(\Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentsController::class)->charges(Request::create('/', 'GET', $q))->getStatusCode();

        $this->assertSame(400, $call(['type' => ['x'], 'q' => 'a']));
        $this->assertSame(400, $call(['type' => [['a' => 'b']]]));
        $this->assertSame(400, $call(['type' => 'bd-unknown']));
        $this->assertSame(200, $call(['type' => 'user', 'q' => 'a']));
        $this->assertSame(200, $call(['type' => 'user', 'q' => ['x']]));
        $this->assertSame(200, $call(['type' => 'host_agency', 'q' => ['x']]));
        $this->assertSame(200, $call(['type' => 'agency', 'q' => ['x']]));
        $this->assertSame(200, $call(['type' => 'bd', 'q' => ['x']]));
        $this->assertSame(200, $call(['type' => 'dash', 'q' => ['x']]));
    }

    public static function badPages(): array
    {
        return ['array' => [['x']], 'text' => ['abc'], '1e99' => ['1e99'], 'zero' => ['0'], 'negative' => ['-3']];
    }

    /** @dataProvider badPages */
    public function test_the_charge_picker_reads_a_bad_page_as_page_one_on_every_type(mixed $page): void
    {
        foreach (['user', 'host_agency', 'agency', 'bd', 'dash'] as $type) {
            $request = Request::create('/', 'GET', ['type' => $type, 'q' => 'a', 'page' => $page]);
            app()->instance('request', $request);
            $status = app(\Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentsController::class)->charges($request)->getStatusCode();
            $this->assertSame(200, $status, "page on type $type");
        }
    }

    public function test_charge_history_ignores_an_array_by_date_or_search_key(): void
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        foreach ([['type' => 'received', 'by_date' => ['x']], ['type' => 'sent', 'by_date' => ['x']], ['type' => 'received', 'search_key' => ['x']]] as $q) {
            foreach (['chargeHistory', 'userChargeCoinsII'] as $method) {
                $request = Request::create('/', 'POST', $q);
                $request->setUserResolver(fn () => $user);
                $this->assertSame(200, app(\Modules\PaymentGateways\Http\Controllers\Api\ChargeHistoryController::class)->$method($request)->getStatusCode(), json_encode($q) . " $method");
            }
        }
    }
}
