<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * wallet_dollars makes sure users.earnings_transfer_enabled exists (payment_gateways and agencies declare it too): its transfer API reads
 * it and its profile switch writes it, so a server with the dollar wallet and neither of them still has the column and the switch never
 * answers 500. A server that has it keeps it and its values. The test drops and re-adds the column (DDL, so no transaction can take it
 * back): the test database only.
 */
class EarningsTransferColumnTest extends TestCase
{
    private const MIG = 'Modules/Wallet/Database/Migrations/2026_11_04_120000_the_dollar_wallet_owns_the_earnings_transfer_column.php';

    private function definition(): ?object
    {
        return DB::selectOne("SELECT COLUMN_TYPE AS t, IS_NULLABLE AS n, COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'earnings_transfer_enabled'");
    }

    protected function tearDown(): void
    {
        if (! Schema::hasColumn('users', 'earnings_transfer_enabled')) {
            DB::statement('ALTER TABLE users ADD COLUMN earnings_transfer_enabled tinyint(1) NOT NULL DEFAULT 0');
        }
        parent::tearDown();
    }

    public function test_the_feature_declares_the_column(): void
    {
        $columns = json_decode((string) file_get_contents(base_path('Modules/Wallet/Database/users-columns.json')), true)['columns'];
        $this->assertSame(
            ['owner' => 'wallet', 'type' => 'tinyint', 'nullable' => false, 'default' => '0'],
            array_intersect_key($columns['earnings_transfer_enabled'], array_flip(['owner', 'type', 'nullable', 'default']))
        );
    }

    public function test_a_server_without_the_column_gets_it_and_the_profile_switch_answers_200(): void
    {
        DB::statement('ALTER TABLE users DROP COLUMN earnings_transfer_enabled');
        $this->assertNull($this->definition());

        (require base_path(self::MIG))->up();

        $d = $this->definition();
        $this->assertNotNull($d);
        $this->assertSame('tinyint(1)', $d->t);
        $this->assertSame('NO', $d->n);
        $this->assertSame('0', (string) $d->d);

        $id = (int) DB::table('users')->insertGetId(['name' => 'QA-fady-wdcol', 'uid' => (string) random_int(10000000, 99999999), 'phone' => '+19990003' . random_int(100, 999), 'email' => 'wdcol' . uniqid() . '@example.test', 'created_at' => now(), 'updated_at' => now()]);
        try {
            $this->assertTrue(\Modules\Wallet\Admin\Controllers\EarningsTransferSwitchController::toggle($id), 'the column is there: the switch answers and blocks');
        } finally {
            DB::table('users')->where('id', $id)->delete();
        }
    }

    public function test_a_server_that_has_the_column_keeps_it_and_its_values(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'QA-fady-wdcol2', 'uid' => (string) random_int(10000000, 99999999), 'phone' => '+19990004' . random_int(100, 999), 'email' => 'wdcol' . uniqid() . '@example.test', 'earnings_transfer_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        try {
            (require base_path(self::MIG))->up();
            (require base_path(self::MIG))->up();

            $this->assertSame(1, (int) DB::table('users')->where('id', $id)->value('earnings_transfer_enabled'));
        } finally {
            DB::table('users')->where('id', $id)->delete();
        }
    }
}
