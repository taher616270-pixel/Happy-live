<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Purchases;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Support\PurchasesAnswer;
use Tests\TestCase;

/**
 * The purchases a country or region account sees are the purchases of ITS users. A purchase row with no buyer type is a user's: the column came after the first purchases
 * (added nullable, all of them users') and a database built fresh has it nullable with no default. An agency's row carries its class and is not a user's even when its id
 * equals one. The rows are committed (the column is made nullable for the test where the database made it NOT NULL, and put back), and removed at the end.
 */
class PurchasesWithoutABuyerTypeAreUsersTest extends TestCase
{
    private bool $madeNullable = false;

    private ?string $originalDefault = null;

    /** @var list<int> */
    private array $logIds = [];

    /** @var list<int> */
    private array $userIds = [];

    private int $country;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('coin_logs') || ! Schema::hasColumn('coin_logs', 'user_type') || ! Schema::hasColumn('users', 'country_id')) {
            $this->markTestSkipped('needs coin_logs.user_type and users.country_id');
        }
        $column = DB::selectOne("SELECT IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coin_logs' AND COLUMN_NAME = 'user_type'");
        $this->originalDefault = DB::selectOne("SELECT COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coin_logs' AND COLUMN_NAME = 'user_type'")->d;
        if ($column->n === 'NO') {
            DB::statement('ALTER TABLE coin_logs MODIFY user_type VARCHAR(255) NULL DEFAULT NULL');
            $this->madeNullable = true;
        }
        $this->country = random_int(700000, 900000);
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('coin_logs')) {
            DB::table('coin_logs')->whereIn('id', $this->logIds)->delete();
            if ($this->madeNullable) {
                // as it was: the NULL rule and the very default it had (a default is the one thing a test must not change for the next class)
                DB::statement('ALTER TABLE coin_logs MODIFY user_type VARCHAR(255) NOT NULL' . ($this->originalDefault === null ? '' : ' DEFAULT ' . DB::getPdo()->quote($this->originalDefault)));
            }
        }
        DB::table('users')->whereIn('id', $this->userIds)->delete();
        parent::tearDown();
    }

    private function user(int $country): int
    {
        return $this->userIds[] = (int) DB::table('users')->insertGetId(['name' => 'pn-' . uniqid(), 'uid' => 'PN' . random_int(1000000, 9999999), 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function purchase(int $userId, ?string $type, int $coins, int $status = 1): void
    {
        $this->logIds[] = (int) DB::table('coin_logs')->insertGetId(['user_id' => $userId, 'user_type' => $type, 'obtained_coins' => $coins, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function total(): float
    {
        return PurchasesAnswer::totalCoins(Carbon::now()->startOfDay(), Carbon::now()->endOfDay(), fn ($q) => $q->where('country_id', $this->country));
    }

    public function test_a_row_with_no_buyer_type_inside_the_scope_is_counted_as_a_users(): void
    {
        $in = $this->user($this->country);
        $out = $this->user($this->country + 1);
        $this->purchase($in, User::class, 100);
        $this->purchase($in, null, 20);
        $this->purchase($out, null, 7000);

        $this->assertSame(120.0, $this->total(), 'the typed row and the untyped one of the scope; the untyped row of another country stays out');
    }

    public function test_an_agencys_row_with_the_id_of_a_user_of_the_scope_is_not_a_users(): void
    {
        $in = $this->user($this->country);
        $this->purchase($in, User::class, 100);
        $this->purchase($in, 'Modules\\PaymentGateways\\Entities\\ShippingAgency', 5000);

        $this->assertSame(100.0, $this->total());
    }

    public function test_only_completed_purchases_count_typed_or_not(): void
    {
        $in = $this->user($this->country);
        $this->purchase($in, null, 20, 1);
        $this->purchase($in, null, 900, 2);
        $this->purchase($in, User::class, 800, 2);

        $this->assertSame(20.0, $this->total());
    }
}
