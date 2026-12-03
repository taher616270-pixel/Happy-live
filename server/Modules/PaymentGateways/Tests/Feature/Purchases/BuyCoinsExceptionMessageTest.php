<?php

namespace Modules\PaymentGateways\Tests\Feature\Purchases;

use Modules\Wallet\Repositories\CoinLogRepository;
use Modules\PaymentGateways\Services\CoinService;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The same class of leak as the Stripe controller's: both CoinService::buyCoins()'s own try/catch and
 * CoinController::buyCoins()'s outer try/catch put $exception->getMessage()
 * directly in the client-facing Common::apiResponse() - either one leaking
 * whatever a gateway/internal exception says (Stripe/Codapay account or
 * config detail included).
 */
class BuyCoinsExceptionMessageTest extends RegressionTestCase
{
    private User $buyer;
    private Coin $coin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);

        $this->buyer = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        Sanctum::actingAs($this->buyer);

        // Stripe is offered only while it has a usable key: without one buyCoins answers before any order is made
        \App\Models\Setting::updateOrCreate(['key' => \Modules\PaymentStripe\Support\StripeKey::SETTING], ['value' => 'sk_test_qa_buycoins']);
        \Illuminate\Support\Facades\Cache::forget(\Modules\PaymentStripe\Support\StripeKey::SETTING);

        $paymentCoin = PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], [
            'title'  => 'qa-leak-pkg-' . uniqid(),
            'status' => 1,
        ]);

        $this->coin = Coin::create([
            'usd'                => 10,
            'coin'               => 1000,
            'status'             => 1,
            'payment_gateway_id' => $paymentCoin->id,
        ]);
    }

    /**
     * Triggers CoinService::buyCoins()'s OWN catch: the repository call
     * inside its try block throws with a distinct marker, which must never
     * reach the response - only the generic message may.
     */
    public function test_service_level_exception_reaches_the_client_as_a_generic_message_only(): void
    {
        Log::spy();

        $marker = 'SERVICE-LEAK-MARKER-' . uniqid();
        $this->mock(CoinLogRepository::class, function ($mock) use ($marker) {
            $mock->shouldReceive('create')->once()->andThrow(new \Exception($marker));
        });

        $response = $this->postJson('/api/coins/buyCoins', ['coin_id' => $this->coin->id]);

        $response->assertStatus(400);
        $body = $response->json();
        $this->assertFalse($body['success'] ?? null);
        $this->assertStringNotContainsString($marker, json_encode($body), 'the raw exception must never reach the client');

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context) use ($marker) {
                return $message === 'CoinService::buyCoins failed'
                    && ($context['exception'] ?? null) === $marker;
            });
    }

    /**
     * Triggers CoinController::buyCoins()'s OWN outer catch by replacing the
     * whole service with a double that throws directly - proves the second,
     * independent catch also never leaks.
     */
    public function test_controller_level_exception_reaches_the_client_as_a_generic_message_only(): void
    {
        Log::spy();

        $marker = 'CONTROLLER-LEAK-MARKER-' . uniqid();
        $this->mock(CoinService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('buyCoins')->once()->andThrow(new \Exception($marker));
        });

        $response = $this->postJson('/api/coins/buyCoins', ['coin_id' => $this->coin->id]);

        $response->assertStatus(400);
        $body = $response->json();
        $this->assertFalse($body['success'] ?? null);
        $this->assertStringNotContainsString($marker, json_encode($body), 'the raw exception must never reach the client');

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context) use ($marker) {
                return $message === 'CoinController::buyCoins failed'
                    && ($context['exception'] ?? null) === $marker;
            });
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
