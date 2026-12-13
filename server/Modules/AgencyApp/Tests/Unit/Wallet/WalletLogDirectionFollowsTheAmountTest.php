<?php

namespace Modules\AgencyApp\Tests\Unit\Wallet;

use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\AgencyApp\Transformers\AgencyWalletLogResource;
use Modules\AgencyApp\Transformers\WalletLogResource;
use Modules\Wallet\Entities\WalletLog;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#124.
 *
 * wallet_logs.amount is the signed change to AVAILABLE money
 * (EnforcesLedgerContract: amount == after_amount - before_amount), and
 * agency_wallet_logs is written by the same ManagesLedgerWallet primitives.
 * Both resources took the direction from `operation` alone, so an 'add' row
 * with a negative amount - an engine salary restatement, or a correction like
 * #99/#116 - reached the app as `in` with abs(amount): the host saw "+8" while
 * the balance went down. The app (LedgerRow) draws the sign and colour from
 * `direction` and shows `amount` as a magnitude, so direction must follow the
 * amount's sign.
 */
class WalletLogDirectionFollowsTheAmountTest extends TestCase
{
    /** [operation, amount, expected direction] */
    public static function rows(): array
    {
        return [
            'add restated down'          => ['add', -8, 'out'],
            'add credit'                 => ['add', 10, 'in'],
            'payout'                     => ['payout', -100, 'out'],
            'payout reversed'            => ['payout_reversed', 50, 'in'],
            'withdrawal hold'            => ['withdrawal_pending', -30, 'out'],
            'withdrawal released'        => ['withdrawal_released', 30, 'in'],
            'subtract'                   => ['subtract', -5, 'out'],
            // Rows written before EnforcesLedgerContract (2026-09-15) logged
            // some debits as positive column deltas. A debit operation stays out.
            'legacy positive payout'     => ['payout', 100, 'out'],
            'legacy positive subtract'   => ['subtract', 5, 'out'],
            // Money returned is incoming whatever the sign: pre-contract rows
            // stored these negative (measured on a client: 4 rows for one user).
            'legacy negative payout reversed'   => ['payout_reversed', -50, 'in'],
            'legacy negative withdrawal release' => ['withdrawal_released', -30, 'in'],
            // A zero row carries no sign; its operation still says which way.
            'zero payout'                => ['payout', 0, 'out'],
            'zero add'                   => ['add', 0, 'in'],
        ];
    }

    private function render(string $resource, $model): array
    {
        $model->setRelation('target', null);
        $model->setRelation('relatedUser', null);
        $model->setRelation('sourceUser', null);

        return (new $resource($model))->toArray(request());
    }

    /** @dataProvider rows */
    public function test_user_wallet_log_direction_follows_the_amount(string $operation, float $amount, string $expected): void
    {
        $log = new WalletLog();
        $log->forceFill(['id' => 1, 'type' => 'user', 'operation' => $operation, 'amount' => $amount, 'created_at' => '2026-09-17 10:00:00']);

        $row = $this->render(WalletLogResource::class, $log);

        $this->assertSame($expected, $row['direction'], "{$operation} {$amount}");
        $this->assertEquals(abs($amount), $row['amount'], 'amount stays a magnitude; the sign is the direction');
    }

    /** @dataProvider rows */
    public function test_agency_wallet_log_direction_follows_the_amount(string $operation, float $amount, string $expected): void
    {
        $log = new AgencyWalletLog();
        $log->forceFill(['id' => 1, 'type' => 'agency_owner', 'operation' => $operation, 'amount' => $amount, 'created_at' => '2026-09-17 10:00:00']);

        $row = $this->render(AgencyWalletLogResource::class, $log);

        $this->assertSame($expected, $row['direction'], "{$operation} {$amount}");
        $this->assertEquals(abs($amount), $row['amount']);
    }
}
