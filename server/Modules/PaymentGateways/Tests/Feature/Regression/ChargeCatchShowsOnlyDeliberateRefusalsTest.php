<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Exceptions\NotInfMoneyException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Exceptions\AgencyWalletFrozenRefused;
use Modules\PaymentGateways\Exceptions\ChargePriceRefused;
use Modules\PaymentGateways\Exceptions\ReceiverBalanceFull;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\Wallet\Support\ConvertRates;

/**
 * #380: the catch inside ChargeController::chargeToUser() and ::chargeToAgency() (charge_to, type user / agency) answers the text of what the service throws ON
 * PURPOSE (a bare \Exception, NotInfMoneyException, ChargePriceRefused, AgencyWalletFrozenRefused, ReceiverBalanceFull) and nothing else: any other class is
 * logged with the exception and answered with the generic translated line. The request goes through every guard in front of the try (the stop switch, the
 * price, the balance), the service is a mock that throws what each case names, the status is 400 for both answers.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Wallet')]
class ChargeCatchShowsOnlyDeliberateRefusalsTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('host_agency', 1);
        Cache::forget('app_feature_status_agencies');
        foreach (['stop_charge' => '0', 'charge_user_to_self' => '1', 'charge_user_to_user' => '1', 'charge_user_to_agent' => '1', 'min_withdraw_shipping' => '10'] as $key => $value) {
            Cache::forget($key);
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
            Cache::forget($key);
        }
        ConvertRates::set(ConvertRates::USER, 10000);
        ConvertRates::set(ConvertRates::AGENT, 8000);
    }

    private function sender(): User
    {
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        DB::table('users_wallets')->updateOrInsert(['user_id' => $from->id], ['balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]);

        return $from;
    }

    private function charge(User $from, string $method, \Throwable $thrown, array $body): array
    {
        $this->mock(ChargeRepoService::class, function ($mock) use ($method, $thrown) {
            $mock->shouldReceive($method)->once()->andThrow($thrown);
        });
        $token = $from->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $from->id);
        Log::spy();

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/agencies/charge_to', $body);

        return [$response->getStatusCode(), $response->json()];
    }

    private function body(array $body): array
    {
        if ($body['type'] === 'user') {
            return $body + ['to_id' => $this->makeUser(['earnings_transfer_enabled' => 0])->id];
        }

        return $body + ['to_id' => $this->insertAgency(['type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()])];
    }

    /** @return array<string, array{0: string, 1: array, 2: \Throwable}> */
    private static function cross(array $cases): array
    {
        $doors = ['chargeToUser' => ['chargeTo', ['type' => 'user', 'usd' => 5]], 'chargeToAgency' => ['chargeToAgency', ['type' => 'agency', 'usd' => 10]]];
        $out = [];
        foreach ($doors as $door => [$method, $body]) {
            foreach ($cases as $name => [$thrown]) {
                $out[$door . ' / ' . $name] = [$method, $body, $thrown];
            }
        }

        return $out;
    }

    public static function deliberate(): array
    {
        return self::cross([
            'a bare Exception' => [new \Exception('BARE-REFUSAL-TEXT')],
            'NotInfMoneyException' => [new NotInfMoneyException('NOT-INF-TEXT')],
            'ChargePriceRefused' => [new ChargePriceRefused('PRICE-REFUSED-TEXT')],
            'AgencyWalletFrozenRefused' => [new AgencyWalletFrozenRefused('FROZEN-REFUSED-TEXT')],
            'ReceiverBalanceFull' => [new ReceiverBalanceFull('RECEIVER-FULL-TEXT')],
        ]);
    }

    public static function internal(): array
    {
        return self::cross([
            'RuntimeException' => [new \RuntimeException('SQLSTATE[23000] secret-table-name')],
            'LogicException' => [new \LogicException('internal invariant name')],
            'a subclass of Exception' => [new class('subclass internal text') extends \Exception {
            }],
        ]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deliberate')]
    public function test_a_deliberate_refusal_is_shown_as_it_is(string $method, array $body, \Throwable $thrown): void
    {
        [$status, $json] = $this->charge($this->sender(), $method, $thrown, $this->body($body));

        $this->assertSame(400, $status);
        $this->assertSame($thrown->getMessage(), $json['message'], 'the refusal is for the user');
        Log::shouldNotHaveReceived('error');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('internal')]
    public function test_any_other_class_is_logged_and_answered_with_the_generic_line(string $method, array $body, \Throwable $thrown): void
    {
        [$status, $json] = $this->charge($this->sender(), $method, $thrown, $this->body($body));

        $this->assertSame(400, $status);
        $this->assertSame(__('api_responses.something_went_wrong'), $json['message']);
        $this->assertStringNotContainsString($thrown->getMessage(), json_encode($json));
        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => ($context['exception'] ?? null) === $thrown)->atLeast()->once();
    }
}
