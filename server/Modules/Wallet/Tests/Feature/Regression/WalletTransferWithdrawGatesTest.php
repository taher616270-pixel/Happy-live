<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MEDIUM-4 / MEDIUM-5 - fraud gates on the wallet transfer & withdraw endpoints.
 *
 * Targets:
 *   Modules/UsersWallet/Http/Controllers/Api/UsersWalletController::transferToUser
 *   Modules/UsersWallet/Http/Controllers/Api/UsersWalletController::requestWithdrawal
 *
 * WalletService::transfer / WalletHelper::createWithdrawal are atomic but do NOT
 * enforce the anti-fraud gates that charge_to enforces. The controllers now
 * mirror them BEFORE moving money:
 *   transfer  -> stop_charge (404), from/to
 *                earnings_transfer_enabled frozen (404), daily minimum (422).
 *   withdraw  -> withdrawWindowOpen (422).
 *
 * These are black-box HTTP tests (real Sanctum token, full middleware stack).
 * Each gate is isolated by opening every OTHER gate, so a 4xx proves exactly
 * the gate under test. A happy-path case proves the gates do not block a
 * legitimate request (no regression).
 *
 * Runs against real MySQL (see RegressionTestCase).
 */
class WalletTransferWithdrawGatesTest extends RegressionTestCase
{

    /** @var string[] setting keys mutated here; cache-cleared on teardown so nothing leaks. */
    private array $touchedSettings = ['stop_charge', 'withdraw_from_day', 'withdraw_to_day', 'limit_daily_withdrawal'];

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasColumn('users', 'earnings_transfer_enabled')) {
            $this->markTestSkipped('users.earnings_transfer_enabled is the agencies feature column');
        }
        if (!Schema::hasTable('personal_access_tokens')) {
            $this->markTestSkipped('personal_access_tokens missing; sanctum not provisioned.');
        }
        $this->putSetting('limit_daily_withdrawal', '1000');
    }

    protected function tearDown(): void
    {
        foreach ($this->touchedSettings as $k) {
            Cache::forget($k);
        }
        parent::tearDown();
    }

    // ---- helpers -----------------------------------------------------------

    private function putSetting(string $key, string $value): void
    {
        Cache::forget($key);
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now(), 'created_at' => now()]
        );
        Cache::forget($key);
    }

    private function openWindow(): void
    {
        $this->putSetting('withdraw_from_day', '1');
        $this->putSetting('withdraw_to_day', '31');
    }

    private function closeWindow(): void
    {
        // A single-day normal window ([d,d], d != today) never contains today.
        $today = (int) date('j');
        $d = $today === 1 ? 2 : 1;
        $this->putSetting('withdraw_from_day', (string) $d);
        $this->putSetting('withdraw_to_day', (string) $d);
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id); // let CheckLatestToken self-heal from DB
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function seedWallet(int $userId, float $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function available(int $userId): float
    {
        $w = DB::table('users_wallets')->where('user_id', $userId)->first();
        if (!$w) {
            return 0.0;
        }
        return round(((float) $w->balance) - ((float) $w->cut_amount) - ((float) $w->pending_amount), 2);
    }

    // ================= MEDIUM-4: transfer gates =============================

    public function test_transfer_blocked_when_charge_is_stopped(): void
    {
        $this->putSetting('stop_charge', '1');   // gate under test
        $this->openWindow();

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 5000);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 1000,
        ]);

        $res->assertStatus(404);
        $this->assertSame(5000.00, $this->available($from->id), 'A blocked transfer moves no money.');
    }

    /** owner decision 11-13: a transfer to a user is a charge, open on any day: the withdraw window is not one of its gates */
    public function test_transfer_is_not_blocked_outside_the_withdraw_window(): void
    {
        $this->putSetting('stop_charge', '0');
        $this->closeWindow();

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 5000);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 1000,
        ]);

        $res->assertStatus(200);
        $this->assertSame(4000.00, $this->available($from->id));
    }

    public function test_transfer_blocked_when_sender_is_frozen(): void
    {
        $this->putSetting('stop_charge', '0');
        $this->openWindow();

        $from = $this->makeUser(['earnings_transfer_enabled' => 1]); // frozen sender
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 5000);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 1000,
        ]);

        $res->assertStatus(404);
        $this->assertSame(5000.00, $this->available($from->id));
    }

    public function test_transfer_blocked_when_receiver_is_frozen(): void
    {
        $this->putSetting('stop_charge', '0');
        $this->openWindow();

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 1]); // frozen receiver
        $this->seedWallet($from->id, 5000);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 1000,
        ]);

        $res->assertStatus(404);
        $this->assertSame(5000.00, $this->available($from->id));
    }

    public function test_transfer_below_the_fixed_minimum_is_refused(): void
    {
        $this->putSetting('stop_charge', '0');
        $this->openWindow();
        // Owner 2026-08-31: limit_daily_withdrawal no longer gates internal
        // transfers — the floor is a fixed $1, so this 1000 must be ignored.
        $this->putSetting('limit_daily_withdrawal', '1000');

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 5000);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 0.5, // below the fixed $1 internal-transfer minimum
        ]);

        $res->assertStatus(422);
        $this->assertSame(5000.00, $this->available($from->id), 'A below-minimum transfer moves no money.');
    }

    public function test_legit_transfer_passes_all_gates_and_debits(): void
    {
        $this->putSetting('stop_charge', '0');
        $this->openWindow();
        $this->putSetting('limit_daily_withdrawal', '1000');

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 5000);
        $this->seedWallet($to->id, 0);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 1000,
        ]);

        $res->assertStatus(200);
        $this->assertSame(4000.00, $this->available($from->id), 'Sender available dropped by exactly the amount.');
        $this->assertSame(1000.00, (float) DB::table('users_wallets')->where('user_id', $to->id)->value('balance'),
            'Receiver balance credited by exactly the amount.');
    }
}
