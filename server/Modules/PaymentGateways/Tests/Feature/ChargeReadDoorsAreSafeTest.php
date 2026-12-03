<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Http\Request;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Http\Controllers\Api\AgencyActivityController;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentLookupsController;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentsController;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeHistoryController;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\Wallet\Entities\Charge;

/**
 * The read doors of the charge feature (Youssef): a history asked with no type, text or an array used to skip the person filter and list the charges
 * of every user to anybody logged in; an array in a query value (period, type, status, id, page, by_date) was cast to a string and answered 500.
 */
final class ChargeReadDoorsAreSafeTest extends AgencyRegressionTestCase
{
    private function chargeOf(int $userId, string $chargerType): void
    {
        (new Charge(['charger_id' => $userId, 'charger_type' => $chargerType, 'user_id' => $userId, 'user_type' => 'user', 'amount' => 5, 'usd' => 0, 'balance_before' => 0, 'agency_id' => 0, 'action_user_id' => $userId]))->save();
    }

    private function hit(object $controller, string $method, array $input, mixed $user, string $verb = 'POST'): \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create('/', $verb, $input);
        app()->instance('request', $request);
        $request->setUserResolver(fn () => $user);

        return $controller->$method($request);
    }

    private function rows(\Symfony\Component\HttpFoundation\Response $response): int
    {
        return count(json_decode($response->getContent(), true)['data'] ?? []);
    }

    public static function notReceivedOrSent(): array
    {
        return ['none' => [null], 'text' => ['zzz'], 'array' => [['x']], 'true' => [true]];
    }

    /** @dataProvider notReceivedOrSent */
    public function test_charge_history_of_another_type_lists_nobody_elses_charges(mixed $type): void
    {
        $me = $this->makeUser(['coin_balance' => 0]);
        $other = $this->makeUser(['coin_balance' => 0]);
        $this->chargeOf($other->id, 'host_agency');
        $input = $type === null ? [] : ['type' => $type];

        $response = $this->hit(app(ChargeHistoryController::class), 'chargeHistory', $input, $me);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0, $this->rows($response), 'another user charge was listed');
    }

    public function test_charge_history_received_and_sent_keep_to_the_person_and_the_date_filter_filters(): void
    {
        $me = $this->makeUser(['coin_balance' => 0]);
        $other = $this->makeUser(['coin_balance' => 0]);
        $this->chargeOf($me->id, 'host_agency');
        $this->chargeOf($other->id, 'host_agency');
        $door = app(ChargeHistoryController::class);

        $this->assertSame(1, $this->rows($this->hit($door, 'chargeHistory', ['type' => 'received'], $me)));
        $this->assertSame(1, $this->rows($this->hit($door, 'chargeHistory', ['type' => 'sent'], $me)));
        $this->assertSame(1, $this->rows($this->hit($door, 'chargeHistory', ['type' => 'received', 'by_date' => date('Y-m-d')], $me)));
        $this->assertSame(0, $this->rows($this->hit($door, 'chargeHistory', ['type' => 'received', 'by_date' => '2099-01-01'], $me)), 'the date filter did not filter');
        $this->assertSame(1, $this->rows($this->hit($door, 'chargeHistory', ['type' => 'received', 'by_date' => ['x']], $me)), 'an array date is no date');
    }

    /** @dataProvider notReceivedOrSent */
    public function test_the_agency_history_doors_with_another_type_list_nobody_elses_charges(mixed $type): void
    {
        $me = $this->makeUser(['coin_balance' => 0]);
        $other = $this->makeUser(['coin_balance' => 0]);
        $this->chargeOf($other->id, 'agency');
        $this->chargeOf($other->id, 'host_agency');
        $door = app(ChargeController::class);
        $input = $type === null ? [] : ['type' => $type];

        foreach (['chargeCoForUsersHistory', 'chargeDollarHistory'] as $method) {
            $response = $this->hit($door, $method, $input, $me, 'GET');
            $this->assertSame(0, $this->rows($response), "$method listed another user charge");
        }
    }

    public function test_the_agent_history_lookup_refuses_a_type_other_than_sent_or_received(): void
    {
        $me = $this->makeUser(['coin_balance' => 0]);
        $this->insertAgency(['app_owner_id' => $me->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        $other = $this->makeUser(['coin_balance' => 0]);
        $this->chargeOf($other->id, 'agency');

        foreach (['zzz', ['x'], true] as $type) {
            $response = $this->hit(app(ChargeAgentLookupsController::class), 'chargeCoForUserHistory', ['type' => $type], $me, 'GET');
            $this->assertSame(422, $response->getStatusCode(), json_encode($type));
            $this->assertSame(0, $this->rows($response), json_encode($type));
        }
    }

    public function test_the_agent_history_lookup_lists_the_sent_and_the_received_charges_of_the_agency_only(): void
    {
        $me = $this->makeUser(['coin_balance' => 0]);
        $otherOwner = $this->makeUser(['coin_balance' => 0]);
        // the agency number is never the owner's user number (the fixtures hand out the same number to a user and an agency in most slots)
        $mine = $this->insertAgency(['id' => $me->id + 7000, 'app_owner_id' => $me->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        $theirs = $this->insertAgency(['id' => $otherOwner->id + 9000, 'app_owner_id' => $otherOwner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        $this->assertNotSame($me->id, $mine);
        $this->assertSame($mine, (int) $me->fresh()->shippingAgency?->id, 'the user does not reach his charge agency: the test would not reach the code');
        $this->actingAs($me);

        $row = fn (array $o): array => $o + ['amount' => 5, 'usd' => 0, 'balance_before' => 0, 'agency_id' => 0, 'action_user_id' => $me->id];
        foreach ([
            // the two sent by my agency
            $row(['charger_id' => $mine, 'charger_type' => 'agency', 'user_id' => $otherOwner->id, 'user_type' => 'user']),
            $row(['charger_id' => $mine, 'charger_type' => 'agency', 'user_id' => $otherOwner->id, 'user_type' => 'user']),
            // the two received by my agency
            $row(['charger_id' => $theirs, 'charger_type' => 'agency', 'user_id' => $mine, 'user_type' => 'agency']),
            $row(['charger_id' => $theirs, 'charger_type' => 'agency', 'user_id' => $mine, 'user_type' => 'agency']),
            // the owner's own user number, as a charger agency and as an agency receiver
            $row(['charger_id' => $me->id, 'charger_type' => 'agency', 'user_id' => $otherOwner->id, 'user_type' => 'user']),
            $row(['charger_id' => $theirs, 'charger_type' => 'agency', 'user_id' => $me->id, 'user_type' => 'agency']),
            // the agency's number under another kind
            $row(['charger_id' => $mine, 'charger_type' => 'user', 'user_id' => $otherOwner->id, 'user_type' => 'user']),
            $row(['charger_id' => $theirs, 'charger_type' => 'agency', 'user_id' => $mine, 'user_type' => 'user']),
            // the other agency's own rows
            $row(['charger_id' => $theirs, 'charger_type' => 'agency', 'user_id' => $theirs, 'user_type' => 'agency']),
        ] as $attributes) {
            (new Charge($attributes))->save();
        }

        $sent = $this->hit(app(ChargeAgentLookupsController::class), 'chargeCoForUserHistory', ['type' => 'sent'], $me, 'GET');
        $received = $this->hit(app(ChargeAgentLookupsController::class), 'chargeCoForUserHistory', ['type' => 'received'], $me, 'GET');

        $this->assertSame(200, $sent->getStatusCode());
        $this->assertSame(2, $this->rows($sent), 'the sent tab is not the two charges the agency sent');
        $this->assertSame(200, $received->getStatusCode());
        $this->assertSame(2, $this->rows($received), 'the received tab is not the two charges sent to the agency');
    }

    public function test_the_agency_activity_doors_answer_no_500_for_an_array_query_value(): void
    {
        $me = $this->makeUser(['coin_balance' => 0]);
        $door = app(AgencyActivityController::class);

        $this->assertLessThan(500, $this->hit($door, 'stats', ['period' => ['x']], $me, 'GET')->getStatusCode());
        $this->assertLessThan(500, $this->hit($door, 'index', ['type' => ['x'], 'status' => ['y']], $me, 'GET')->getStatusCode());
        $this->assertLessThan(500, $this->hit($door, 'index', ['type' => ['x']], $me, 'GET')->getStatusCode());
        $this->assertLessThan(500, $this->hit($door, 'index', ['status' => ['y']], $me, 'GET')->getStatusCode());
    }

    public function test_search_user_agency_answers_200_for_an_array_id_in_both_branches(): void
    {
        $me = $this->makeUser(['coin_balance' => 0]);

        foreach (['user', 'agency', 'bd', null] as $type) {
            $input = ['id' => ['x']] + ($type === null ? [] : ['type' => $type]);
            $this->assertSame(200, $this->hit(app(ChargeController::class), 'getUserAgency', $input, $me)->getStatusCode(), (string) $type);
        }
    }

    public static function wrongPages(): array
    {
        return ['array' => [['x']], 'text' => ['abc'], '1e99' => ['1e99'], 'zero' => ['0'], 'negative' => ['-3']];
    }

    /** @dataProvider wrongPages */
    public function test_a_wrong_page_is_really_page_one(mixed $page): void
    {
        $tag = 'pgreadtest' . random_int(1000, 9999);
        for ($i = 0; $i < 12; $i++) {
            $this->makeUser(['coin_balance' => 0, 'name' => "$tag $i"]);
        }
        $me = $this->makeUser(['coin_balance' => 0]);

        $response = $this->hit(app(ChargeAgentsController::class), 'charges', ['type' => 'user', 'q' => $tag, 'page' => $page], $me, 'GET');
        $body = json_decode($response->getContent(), true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $body['current_page']);
        $this->assertCount(10, $body['data']);
    }

    public function test_a_valid_page_is_honoured(): void
    {
        $tag = 'pgreadtest' . random_int(1000, 9999);
        for ($i = 0; $i < 12; $i++) {
            $this->makeUser(['coin_balance' => 0, 'name' => "$tag $i"]);
        }
        $me = $this->makeUser(['coin_balance' => 0]);

        $body = json_decode($this->hit(app(ChargeAgentsController::class), 'charges', ['type' => 'user', 'q' => $tag, 'page' => '2'], $me, 'GET')->getContent(), true);

        $this->assertSame(2, $body['current_page']);
        $this->assertCount(2, $body['data']);
    }
}
