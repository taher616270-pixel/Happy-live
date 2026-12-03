<?php

namespace Modules\PaymentGateways\Tests\Feature\ApiContract;

use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use Tests\Feature\ApiContract\ResponseShapeContractTest;

use Modules\AgencyApp\Entities\Agency;
use Modules\Wallet\Entities\Charge;
use Modules\PaymentGateways\Entities\ChargeValue;
use Modules\PaymentGateways\Entities\Coin;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ReturnCharge;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Stage 12 turned money columns from DOUBLE into DECIMAL. PDO hands a DECIMAL
 * back as a string ("0.9900"), so a model with no cast on such a column puts a
 * string on the wire where the app was built against a number - the
 * 2026-09-15 break, again, via coins.usd (#409).
 *
 * This file is the inventory of every column those migrations moved to
 * DECIMAL, with what each one does on the way out:
 *
 *   API_MODELS   an Eloquent model serialises it into a response. It must
 *                carry a numeric cast - proved here by feeding the model the
 *                exact string MySQL returns and reading the JSON back.
 *   NOT_ON_API   nothing on the api surface reads it (admin grids, jobs,
 *                webhooks that only write). A string is harmless there; the
 *                reason is the audit trail, and the schema check keeps the
 *                entry honest.
 *
 * BIGINT conversions are not here: they come back from PDO as int.
 *
 * The end-to-end half lives in ResponseShapeContractTest (coins.list and
 * coins.payment record data[].usd as a number).
 */
class DecimalColumnsReachTheWireAsNumbersTest extends TestCase
{
    use RequiresFeatures;

    /** @var list<string> the features whose tables and screens these tests read */
    protected array $needsFeatures = ['AgencyApp'];

    /** model => [column => DECIMAL scale used for the raw value] */
    private const API_MODELS = [
        Coin::class => ['usd' => 4],
        Charge::class => ['balance_before' => 2, 'usd' => 14],
        ChargeValue::class => ['usd' => 14],
        CoinLog::class => ['paid_usd' => 14],
        ReturnCharge::class => ['coins' => 2, 'charger_amount' => 2, 'receiver_amount' => 2, 'usd' => 14],
        User::class => ['old_usd' => 4, 'target_token_usd' => 4, 'target_usd' => 4, 'gold' => 4],
        Agency::class => ['old_usd' => 4, 'target_token_usd' => 4, 'target_usd' => 4],
        UserTargetEarning::class => ['pending_earning_usd' => 4],
    ];

    /** table.column => why no response carries it from a model */
    private const NOT_ON_API = [
        'payment_method_histories.amount' => 'no model, no route: dead table kept for history',
        'earning_payout_transactions.amount' => 'admin salary pages only (EarningsAction, EarningPayoutHistoryController)',
        'earning_payout_transactions.before_pay' => 'admin salary pages only',
        'earning_payout_transactions.after_pay' => 'admin salary pages only',
        'nowpayments_orders.amount_received' => 'NowPaymentsController only creates and updates it; answers are redirects',
        'nowpayments_orders.pay_amount' => 'NowPaymentsController only creates and updates it; answers are redirects',
        'nowpayments_orders.price_amount' => 'NowPaymentsController only creates and updates it; answers are redirects',
        'realtime_projects.balance' => 'monthly console job and UserHandling only',
        'realtime_projects.used' => 'monthly console job and UserHandling only',
    ];

    public function test_every_inventoried_column_is_really_decimal_in_the_schema(): void
    {
        $this->requireFeatures('PaymentNowPayments');
        // If one of these is not DECIMAL the inventory is describing a column
        // that no longer exists, and the proofs below prove nothing.
        $columns = [];
        foreach (self::API_MODELS as $model => $cols) {
            foreach (array_keys($cols) as $col) {
                $columns[] = [(new $model)->getTable(), $col];
            }
        }
        foreach (array_keys(self::NOT_ON_API) as $key) {
            $columns[] = explode('.', $key, 2);
        }

        $missing = [];
        $notDecimal = [];
        foreach ($columns as [$table, $col]) {
            $row = DB::selectOne(
                'SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $col]
            );
            if ($row === null) {
                $missing[] = "{$table}.{$col}";
            } elseif (strtolower($row->t) !== 'decimal') {
                $notDecimal[] = "{$table}.{$col}";
            }
        }

        $this->assertSame([], $missing, 'not in the test schema: drop them from the inventory');
        $this->assertSame([], $notDecimal, 'not DECIMAL: drop them from the inventory');
    }

    public function test_a_model_that_serialises_a_decimal_column_casts_it_to_a_number(): void
    {
        foreach (self::API_MODELS as $class => $cols) {
            /** @var Model $model */
            $model = new $class;

            $raw = [];
            foreach ($cols as $col => $scale) {
                $raw[$col] = '7.' . str_repeat('5', $scale);
            }
            $model->setRawAttributes($raw, true);

            $json = json_decode($model->toJson(), true);

            foreach ($cols as $col => $scale) {
                $this->assertArrayHasKey($col, $json, "{$class}::{$col} is missing from the JSON.");
                $this->assertFalse(
                    is_string($json[$col]),
                    "{$class}::{$col} serialises as the string \"{$json[$col]}\": a DECIMAL column with no cast. "
                    . "Add '{$col}' => 'float' to \$casts."
                );
                $this->assertTrue(is_int($json[$col]) || is_float($json[$col]), "{$class}::{$col} is not a JSON number.");
            }
        }
    }

    public function test_the_cast_keeps_the_value_the_app_prices_with(): void
    {
        // 0.9900 must reach the app as 0.99, not 0 and not 0.9899999...
        $coin = new Coin;
        $coin->setRawAttributes(['usd' => '0.9900'], true);

        $this->assertSame('{"usd":0.99}', $coin->toJson());
    }
}
