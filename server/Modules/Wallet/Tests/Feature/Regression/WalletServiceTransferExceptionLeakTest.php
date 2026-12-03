<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Wallet\Exceptions\NotInfMoneyException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Repositories\WalletRepositoryInterface;
use Modules\Wallet\Services\WalletService;

/**
 * meow-live-backend#380: WalletService::transfer()'s catch block
 * caught every Exception (its own deliberate "Insufficient balance." refusal
 * AND any genuine failure from the wallet repo - a QueryException, a lock
 * timeout) and forwarded $e->getMessage() verbatim into the returned array's
 * 'message' key. UsersWalletController::transferToUser() reads that key
 * straight into the client response, so anything the wallet repo threw
 * reached the user unfiltered.
 *
 * Fix: the balance refusal now throws NotInfMoneyException (the class this
 * codebase already uses for this exact "safe, user-facing" case elsewhere -
 * see UsersWalletController::handleRequest()), and the generic catch logs the
 * detail and returns a generic message instead of forwarding it.
 */
class WalletServiceTransferExceptionLeakTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['users_wallets', 'wallet_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function seedWallet(int $userId, float $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    public function test_insufficient_balance_is_still_a_clean_safe_message(): void
    {
        $from = $this->makeUser();
        $to = $this->makeUser();
        $this->seedWallet($from->id, 0.5);
        $this->seedWallet($to->id, 0);

        $result = app(WalletService::class)->transfer($from->id, $to->id, 1.0);

        $this->assertSame('error', $result['status']);
        $this->assertSame('Insufficient balance.', $result['message']);
    }

    public function test_an_internal_repository_failure_is_hidden_from_the_returned_message(): void
    {
        $from = $this->makeUser();
        $to = $this->makeUser();
        $this->seedWallet($from->id, 100);
        $this->seedWallet($to->id, 0);

        $marker = 'SQLSTATE[HY000] wallet-repo-marker-leak-' . uniqid();

        $this->mock(WalletRepositoryInterface::class, function ($mock) use ($marker) {
            $mock->shouldReceive('getWalletByUserId')->andReturn((object) ['id' => 1]);
            $mock->shouldReceive('createWallet')->andReturn((object) ['id' => 1]);
            $mock->shouldReceive('updateWallet')->andThrow(new \RuntimeException($marker));
        });

        Log::spy();

        $result = app(WalletService::class)->transfer($from->id, $to->id, 1.0);

        $this->assertSame('error', $result['status']);
        $this->assertNotSame($marker, $result['message']);
        $this->assertStringNotContainsString('SQLSTATE', $result['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $logged, array $context) use ($marker, $from, $to) {
                return $logged === 'WalletService::transfer failed'
                    && ($context['error'] ?? null) === $marker
                    && ($context['from_user_id'] ?? null) === $from->id
                    && ($context['to_user_id'] ?? null) === $to->id;
            });
    }

    public function test_the_insufficient_balance_exception_is_the_dedicated_safe_class(): void
    {
        $source = file_get_contents(base_path('Modules/Wallet/Services/WalletService.php'));

        $this->assertStringContainsString(
            "throw new \\Modules\\Wallet\\Exceptions\\NotInfMoneyException('Insufficient balance.')",
            $source,
            'the balance refusal must stay a dedicated safe-exception class, not a bare '
            . '\\Exception that a broadened catch could confuse with a real internal failure.'
        );
    }
}
