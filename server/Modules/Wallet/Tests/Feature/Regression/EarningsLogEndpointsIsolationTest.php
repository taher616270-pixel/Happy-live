<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only earnings/coins log endpoints — smoke + IDOR guard.
 *
 * Targets:
 *   GET /api/coins-log
 *     Modules/Wallet/Http/Controllers/Api/CoinsLogController::index
 *   GET /api/agencies/wallet-log
 *     Modules/AgencyApp/Http/Controllers/Api/V2/AgencyAppController::walletLog
 *
 * Both endpoints scope by $request->user()->id derived from the bearer token.
 * They accept NO user_id parameter, so a caller can only ever read their own
 * rows. These tests prove:
 *   1. an authenticated user gets 200 with their own rows,
 *   2. a second user's rows never appear — even when a spoofed ?user_id=<victim>
 *      is supplied (it must be ignored),
 *   3. an unauthenticated request is rejected,
 *   4. (wallet-log) the response never leaks the host share % or the
 *      diamond/coin conversion rate — only id/direction/title/counterpart/
 *      amount/created_at are exposed.
 *
 * Runs against real MySQL (see RegressionTestCase).
 */
class EarningsLogEndpointsIsolationTest extends RegressionTestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['personal_access_tokens', 'user_coin_logs', 'wallet_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function seedCoinLog(int $userId, int $amount): void
    {
        DB::table('user_coin_logs')->insert([
            'user_id'       => $userId,
            'type'          => 'app_charge',
            'sub_type'      => 'qa',
            'amount'        => $amount,
            'amount_before' => 0,
            'from_date'     => now(),
            'to_date'       => now(),
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    private function seedWalletLog(int $userId, float $amount, string $operation = 'add', string $type = 'user'): void
    {
        DB::table('wallet_logs')->insert([
            'wallet_id'      => 0,
            'user_id'        => $userId,
            'amount'         => $amount,
            'operation'      => $operation,
            'type'           => $type,
            'before_amount'  => 0,
            'after_amount'   => $amount,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    // ---- coins-log ---------------------------------------------------------

    public function test_coins_log_returns_only_the_authenticated_users_rows(): void
    {
        $me = $this->makeUser();
        $other = $this->makeUser();
        $this->seedCoinLog($me->id, 111);
        $this->seedCoinLog($other->id, 222);

        // Adversarial: spoof another user's id in the query — it must be ignored.
        $res = $this->actingAsUser($me)->getJson('/api/coins-log?user_id=' . $other->id);
        $res->assertStatus(200);

        $amounts = collect($res->json('data'))->pluck('amount')->all();
        $this->assertContains(111, $amounts, "My own coin log must appear.");
        $this->assertNotContains(222, $amounts, "Another user's coin log must NEVER appear (no IDOR).");
    }

    public function test_coins_log_requires_authentication(): void
    {
        $res = $this->getJson('/api/coins-log');
        $this->assertContains($res->getStatusCode(), [401, 403, 500],
            'Unauthenticated coins-log must not return 200.');
        $this->assertNotSame(200, $res->getStatusCode());
    }

    // ---- wallet-log ---------------------------------------------------------

    public function test_wallet_log_returns_only_the_authenticated_users_rows(): void
    {
        $this->needs([], ['api/agencies/wallet-log']);
        $me = $this->makeUser();
        $other = $this->makeUser();
        $this->seedWalletLog($me->id, 111.00);
        $this->seedWalletLog($other->id, 222.00);

        // Adversarial: spoof another user's id in the query — it must be ignored.
        $res = $this->actingAsUser($me)->getJson('/api/agencies/wallet-log?user_id=' . $other->id);
        $res->assertStatus(200);

        $amounts = collect($res->json('data'))->pluck('amount')->all();
        $this->assertContains(111, $amounts, "My own wallet log must appear.");
        $this->assertNotContains(222, $amounts, "Another user's wallet log must NEVER appear (no IDOR).");
    }

    public function test_wallet_log_returns_200_for_a_user_with_no_movements(): void
    {
        $this->needs([], ['api/agencies/wallet-log']);
        $me = $this->makeUser();

        $res = $this->actingAsUser($me)->getJson('/api/agencies/wallet-log');
        $res->assertStatus(200);
        $this->assertSame([], $res->json('data'), 'A user with no wallet movements gets an empty, well-formed list.');
    }

    public function test_wallet_log_requires_authentication(): void
    {
        $res = $this->getJson('/api/agencies/wallet-log');
        $this->assertNotSame(200, $res->getStatusCode(),
            'Unauthenticated wallet-log must not return 200.');
    }

    public function test_wallet_log_response_never_leaks_host_share_or_conversion_rate(): void
    {
        $this->needs([], ['api/agencies/wallet-log']);
        $me = $this->makeUser();
        $this->seedWalletLog($me->id, 111.00);

        $res = $this->actingAsUser($me)->getJson('/api/agencies/wallet-log');
        $res->assertStatus(200);

        $row = collect($res->json('data'))->first();
        $this->assertNotNull($row, 'Expected the seeded row to come back.');
        $this->assertSame(
            ['id', 'direction', 'title', 'counterpart', 'amount', 'created_at'],
            array_keys($row),
            'wallet-log must expose only id/direction/title/counterpart/amount/created_at — '
            . 'never the host share % (Target::usd) nor the diamond/coin conversion rate.'
        );
    }
}
