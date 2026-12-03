<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * payment_gateways makes sure users.earnings_transfer_enabled exists (the agencies declare it too): its charge API reads it and refuses
 * every transfer while it is 1. A server that has the column keeps it as it is; a server without it gets the column back with the definition
 * every server has (tinyint(1) NOT NULL DEFAULT 0). The test drops and re-adds the column (DDL, so no transaction can take it back):
 * the test database only.
 */
class EarningsTransferColumnTest extends TestCase
{
    private const MIG = 'Modules/PaymentGateways/Database/Migrations/2026_11_04_110000_the_gateways_own_the_earnings_transfer_column.php';

    private function definition(): ?object
    {
        return DB::selectOne("SELECT COLUMN_TYPE AS t, IS_NULLABLE AS n, COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'earnings_transfer_enabled'");
    }

    private ?string $columnBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        // where the column stands in users: the table must end the test with it in the same place (the column before it)
        $this->columnBefore = DB::selectOne("SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND ORDINAL_POSITION = (SELECT ORDINAL_POSITION - 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'earnings_transfer_enabled')")?->c;
    }

    protected function tearDown(): void
    {
        $after = $this->columnBefore === null ? '' : ' AFTER `' . $this->columnBefore . '`';
        DB::statement(Schema::hasColumn('users', 'earnings_transfer_enabled')
            ? 'ALTER TABLE users MODIFY COLUMN earnings_transfer_enabled tinyint(1) NOT NULL DEFAULT 0' . $after
            : 'ALTER TABLE users ADD COLUMN earnings_transfer_enabled tinyint(1) NOT NULL DEFAULT 0' . $after);
        parent::tearDown();
    }

    public function test_the_feature_declares_the_column(): void
    {
        $columns = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/Database/users-columns.json')), true)['columns'];
        $this->assertSame(
            ['owner' => 'payment_gateways', 'type' => 'tinyint', 'nullable' => false, 'default' => '0'],
            array_intersect_key($columns['earnings_transfer_enabled'], array_flip(['owner', 'type', 'nullable', 'default']))
        );
    }

    public function test_a_server_without_the_column_gets_it_back_as_every_server_has_it(): void
    {
        DB::statement('ALTER TABLE users DROP COLUMN earnings_transfer_enabled');
        $this->assertNull($this->definition());

        (require base_path(self::MIG))->up();

        $d = $this->definition();
        $this->assertNotNull($d);
        $this->assertSame('tinyint(1)', $d->t);
        $this->assertSame('NO', $d->n);
        $this->assertSame('0', (string) $d->d);
    }

    public function test_a_server_that_has_the_column_keeps_it_and_its_values(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'QA-fady-col', 'uid' => (string) random_int(10000000, 99999999), 'email' => 'col' . uniqid() . '@example.test', 'earnings_transfer_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        try {
            (require base_path(self::MIG))->up();
            (require base_path(self::MIG))->up();

            $this->assertSame(1, (int) DB::table('users')->where('id', $id)->value('earnings_transfer_enabled'));
        } finally {
            DB::table('users')->where('id', $id)->delete();
        }
    }
}
