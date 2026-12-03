<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomOwnerChargeController;
use Modules\VoiceRooms\Services\RoomEarningsToCoins;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #380: RoomOwnerChargeController::charge_co_for_owner() answers the text of the bare \Exception the service throws ON PURPOSE (its refusals are for the owner who
 * pressed charge), and nothing else: any other class (a database failure, a wrapped internal one) is logged with the exception and answered with the generic
 * translated line. The status stays 422 for both. The service is a mock that throws what each case names.
 */
class RoomOwnerChargeShowsOnlyTheBareExceptionTest extends RegressionTestCase
{
    private function charge(\Throwable $thrown): array
    {
        $this->mock(RoomEarningsToCoins::class, function ($mock) use ($thrown) {
            $mock->shouldReceive('chargeCoinsFromOwner')->once()->andThrow($thrown);
        });
        $user = $this->makeUser(['coin_balance' => 0]);
        $request = Request::create('/api/charge_dollar_for_owner', 'POST', ['amount' => 5, 'id' => $user->id]);
        $request->setUserResolver(fn () => $user);

        Log::spy();
        $response = app(RoomOwnerChargeController::class)->charge_co_for_owner($request);

        return [$response->getStatusCode(), json_decode($response->getContent(), true)];
    }

    public function test_the_bare_exception_of_the_service_is_shown_as_it_is(): void
    {
        [$status, $body] = $this->charge(new \Exception('LOW-BALANCE-TEXT-FOR-THE-OWNER'));

        $this->assertSame(422, $status);
        $this->assertSame('LOW-BALANCE-TEXT-FOR-THE-OWNER', $body['message']);
        Log::shouldNotHaveReceived('error');
    }

    /** @return array<string, array{0: \Throwable}> */
    public static function internalFailures(): array
    {
        return [
            'RuntimeException' => [new \RuntimeException('SQLSTATE[23000] secret-table-name')],
            'LogicException' => [new \LogicException('internal invariant name')],
            'TypeError' => [new \TypeError('Argument #1 must be of type App\\Secret')],
            'a subclass of Exception' => [new class('subclass text') extends \Exception {
            }],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('internalFailures')]
    public function test_any_other_class_is_logged_and_answered_with_the_generic_line(\Throwable $thrown): void
    {
        if (! $thrown instanceof \Exception) {
            // a TypeError is not an Exception: the controller's catch does not take it, so it is not echoed either (it reaches the exception handler)
            $this->expectException(\TypeError::class);
        }
        [$status, $body] = $this->charge($thrown);

        $this->assertSame(422, $status);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);
        $this->assertStringNotContainsString($thrown->getMessage(), json_encode($body));
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => ($context['exception'] ?? null) === $thrown);
    }
}
