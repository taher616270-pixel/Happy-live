<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Games;

use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Http\Controllers\LeaderCCgameController;
use Tests\TestCase;

/**
 * A provider callback that throws answers a bare 500 and logs the class and the code, never the message (a
 * QueryException carries the SQL with its values).
 */
final class LeaderCcFailureAnswerTest extends TestCase
{
    public function test_a_throwing_callback_does_not_send_or_log_the_exception_message(): void
    {
        $secret = 'SELECT * FROM users WHERE email = victim@example.com';
        $logged = null;
        Log::shouldReceive('error')->once()->andReturnUsing(function (string $message, array $context = []) use (&$logged): void {
            $logged = [$message, $context];
        });

        $controller = app(LeaderCCgameController::class);
        $safe = new \ReflectionMethod($controller, 'safe');
        $answer = $safe->invoke($controller, fn () => throw new \RuntimeException($secret, 7));

        $this->assertStringNotContainsString('victim', json_encode($answer->getData()));
        $this->assertSame(['error' => \RuntimeException::class, 'code' => 7], $logged[1]);
        $this->assertStringNotContainsString('victim', json_encode($logged));
    }
}
