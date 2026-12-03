<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migration 2026_11_03_150000 (the operation key belongs to the actor) on old data. It builds a unique, so rows of one actor that share a key
 * and a type (possible in a table that never had the old unique) must not stop the deploy, and none of them may be lost.
 * The real table is set aside for each test and put back after (DDL cannot be rolled back with a transaction).
 */
class ShippingKeyMigrationOnOldRowsTest extends TestCase
{
    private const TABLE = 'shipping_admin_transactions';

    private const ASIDE = 'shipping_admin_transactions_aside_test';

    /** true only once the real table has been set aside: a setUp that threw before that must not drop the real table in tearDown */
    private bool $moved = false;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists(self::ASIDE);
        Schema::rename(self::TABLE, self::ASIDE);
        $this->moved = true;
    }

    protected function tearDown(): void
    {
        if ($this->moved) {
            Schema::dropIfExists(self::TABLE);
            if (Schema::hasTable(self::ASIDE)) {
                Schema::rename(self::ASIDE, self::TABLE);
            }
        }
        parent::tearDown();
    }

    private function oldTable(bool $withOldUnique): void
    {
        Schema::create(self::TABLE, function (Blueprint $table) use ($withOldUnique) {
            $table->bigIncrements('id');
            $table->string('operation_key', 64);
            $table->string('type', 40);
            $table->string('operation', 20);
            $table->string('sender_type', 40);
            $table->unsignedBigInteger('sender_id');
            $table->string('receiver_type', 40);
            $table->unsignedBigInteger('receiver_id');
            $table->bigInteger('coins');
            $table->bigInteger('before_amount')->default(0);
            $table->bigInteger('after_amount')->default(0);
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            if ($withOldUnique) {
                $table->unique(['operation_key', 'type'], 'shipping_admin_tx_key_type_unique');
            }
        });
    }

    private function row(string $key, int $sender, int $coins = 100): int
    {
        return (int) DB::table(self::TABLE)->insertGetId([
            'operation_key' => $key, 'type' => 'shipping_fund_out', 'operation' => 'fund', 'sender_type' => 'admin', 'sender_id' => $sender,
            'receiver_type' => 'agency', 'receiver_id' => 9, 'coins' => $coins, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function migrate(): void
    {
        $migration = require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_03_150000_shipping_admin_transactions_key_belongs_to_its_actor.php');
        $migration->up();
    }

    public function test_a_table_without_any_unique_and_a_repeated_key_of_one_actor_migrates_and_keeps_every_row(): void
    {
        $this->oldTable(false);
        $first = $this->row('dup-key', 7, 100);
        $second = $this->row('dup-key', 7, 250);
        $third = $this->row('dup-key', 7, 400);
        $other = $this->row('dup-key', 8, 50);

        $this->migrate();

        $this->assertSame(4, DB::table(self::TABLE)->count(), 'no row is deleted');
        $this->assertSame([100, 250, 400, 50], DB::table(self::TABLE)->orderBy('id')->pluck('coins')->map(fn ($c) => (int) $c)->all(), 'no amount changes');
        $this->assertSame('dup-key', DB::table(self::TABLE)->where('id', $first)->value('operation_key'), 'the first row keeps the key the idempotency reads');
        $this->assertSame('dup-key', DB::table(self::TABLE)->where('id', $other)->value('operation_key'), 'another actor keeps its own key');
        $this->assertSame('dup-key#' . $second, DB::table(self::TABLE)->where('id', $second)->value('operation_key'));
        $this->assertSame('dup-key#' . $third, DB::table(self::TABLE)->where('id', $third)->value('operation_key'));
        $this->assertTrue(Schema::hasIndex(self::TABLE, 'shipping_admin_tx_key_type_sender_unique'));
    }

    public function test_after_it_the_same_actor_cannot_repeat_a_key_but_another_actor_can(): void
    {
        $this->oldTable(false);
        $this->row('k1', 7);
        $this->row('k1', 7);

        $this->migrate();

        $this->row('k1', 9);   // another actor: accepted
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $this->row('k1', 7);   // the same actor: refused by the new unique
    }

    public function test_a_key_of_the_full_length_still_fits_its_suffix(): void
    {
        $this->oldTable(false);
        $key = str_repeat('a', 64);
        $this->row($key, 7);
        $second = $this->row($key, 7);

        $this->migrate();

        $renamed = (string) DB::table(self::TABLE)->where('id', $second)->value('operation_key');
        $this->assertSame(64, strlen($renamed));
        $this->assertStringEndsWith('#' . $second, $renamed);
    }

    public function test_the_table_that_kept_the_old_unique_changes_its_index_and_loses_nothing(): void
    {
        $this->oldTable(true);
        $this->row('a', 7);
        $this->row('b', 7);

        $this->migrate();
        $this->migrate();   // a second run is a no-op

        $this->assertSame(2, DB::table(self::TABLE)->count());
        $this->assertFalse(Schema::hasIndex(self::TABLE, 'shipping_admin_tx_key_type_unique'));
        $this->assertTrue(Schema::hasIndex(self::TABLE, 'shipping_admin_tx_key_type_sender_unique'));
        $this->assertSame(['a', 'b'], DB::table(self::TABLE)->orderBy('id')->pluck('operation_key')->all());
    }
}
