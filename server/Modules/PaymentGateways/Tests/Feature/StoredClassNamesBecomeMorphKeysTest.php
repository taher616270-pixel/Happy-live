<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\Wallet\Entities\CoinLog;
use Modules\Wallet\Helpers\CoinHelper;
use Tests\TestCase;

/**
 * A pending coin_log written before the class moved says 'App\Models\ShippingAgency'. The class is gone, so the owner could not be
 * loaded and the paid recharge was never credited. The migration turns the stored class name into the fixed key; after it the log
 * credits once. No transaction wrapper: the rows are committed and removed by the test.
 */
class StoredClassNamesBecomeMorphKeysTest extends TestCase
{
    private const OLD = 'App\Models\ShippingAgency';

    private int $agencyId = 0;
    private int $logId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // a DB::listen written in this module is gated by the feature's own switch, read with a query: warm it before any listener exists
        \App\Support\FeatureSwitch::isOn('payment_gateways');
        \Modules\Wallet\Support\CoinLogOwners::flush();
        \Modules\AgencyApp\Services\Agencies\AgencyWalletSeams::register();

        $this->agencyId = DB::table('agencies')->insertGetId([
            'name' => 'MK-' . Str::random(6), 'type' => 2, 'coins' => 100, 'is_frozen' => 0, 'app_owner_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->logId = DB::table('coin_logs')->insertGetId([
            'obtained_coins' => 300, 'user_id' => $this->agencyId, 'user_type' => self::OLD, 'method' => 'opay', 'status' => 0,
            'trx' => 'mk-' . Str::random(12), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('coin_logs')->where('id', $this->logId)->delete();
        DB::table('agencies')->where('id', $this->agencyId)->delete();
        parent::tearDown();
    }

    private function migrate(): void
    {
        $file = glob(module_path('PaymentGateways', 'Database/Migrations/*_charge_agency_stored_class_names_to_morph_keys.php'))[0];
        (require $file)->up();
    }

    private function coins(): int
    {
        return (int) DB::table('agencies')->where('id', $this->agencyId)->value('coins');
    }

    public function test_the_model_answers_to_its_fixed_key(): void
    {
        $this->assertSame('shipping_agency', (new ShippingAgency())->getMorphClass());
        $this->assertSame(ShippingAgency::class, Relation::getMorphedModel('shipping_agency'));
    }

    public function test_before_the_migration_the_old_name_credits_nothing(): void
    {
        try {
            $credited = CoinHelper::applyCoinLog(CoinLog::findOrFail($this->logId));
        } catch (\Throwable $e) {
            $credited = false;
        }

        $this->assertFalse($credited);
        $this->assertSame(100, $this->coins());
    }

    public function test_after_the_migration_the_log_credits_once(): void
    {
        $this->migrate();
        $this->assertSame('shipping_agency', DB::table('coin_logs')->where('id', $this->logId)->value('user_type'));

        $log = CoinLog::findOrFail($this->logId);
        $this->assertInstanceOf(ShippingAgency::class, $log->owner);

        $this->assertNotFalse(CoinHelper::applyCoinLog($log));
        $this->assertSame(400, $this->coins());

        $this->assertFalse(CoinHelper::applyCoinLog(CoinLog::findOrFail($this->logId)));
        $this->assertSame(400, $this->coins());

        $this->migrate();
        $this->assertSame('shipping_agency', DB::table('coin_logs')->where('id', $this->logId)->value('user_type'));
    }

    public function test_far_apart_old_rows_are_updated_by_their_ids_and_the_rows_between_are_untouched(): void
    {
        $base = (int) DB::table('coin_logs')->max('id') + 10;
        $row = fn (int $id, string $type) => [
            'id' => $id, 'obtained_coins' => 1, 'user_id' => $this->agencyId, 'user_type' => $type, 'method' => 'opay', 'status' => 1,
            'trx' => 'mk-' . Str::random(12), 'created_at' => now(), 'updated_at' => now(),
        ];
        $ids = [$base, $base + 1_000_000, $base + 2_000_000];
        DB::table('coin_logs')->insert([$row($ids[0], self::OLD), $row($ids[1], 'user'), $row($ids[2], self::OLD)]);

        $updates = [];
        DB::listen(function ($q) use (&$updates) {
            if (str_starts_with(strtolower($q->sql), 'update `coin_logs`')) {
                $updates[] = $q->sql;
            }
        });

        try {
            $this->migrate();

            $this->assertSame('shipping_agency', DB::table('coin_logs')->where('id', $ids[0])->value('user_type'));
            $this->assertSame('shipping_agency', DB::table('coin_logs')->where('id', $ids[2])->value('user_type'));
            $this->assertSame('user', DB::table('coin_logs')->where('id', $ids[1])->value('user_type'));
            $this->assertNotEmpty($updates);
            foreach ($updates as $sql) {
                $this->assertStringNotContainsString('between', strtolower($sql), 'an id range would lock the gap between far-apart rows');
            }
        } finally {
            DB::table('coin_logs')->whereIn('id', $ids)->delete();
        }
    }
}
