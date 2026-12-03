<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The charge agency lists the agents who opted in (users.appear_charger_agency) in POST /api/agencies/search-agent and writes the flag
 * from its own card, so payment_gateways makes sure the column exists even when the agencies feature (which declares it too) is not
 * installed. A server that has it keeps it as it is; a server without it gets it with the definition every server has
 * (tinyint(1) NOT NULL DEFAULT 1). Without the column the picker of the charging screens answered 500 "Unknown column". The test drops and
 * re-adds the column (DDL, so no transaction can take it back): the test database only.
 */
class ChargerAgencyColumnTest extends TestCase
{
    private const MIG = 'Modules/PaymentGateways/Database/Migrations/2026_11_06_100000_the_gateways_own_the_appear_charger_agency_column.php';

    private ?int $userId = null;

    private function definition(): ?object
    {
        return DB::selectOne("SELECT COLUMN_TYPE AS t, IS_NULLABLE AS n, COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'appear_charger_agency'");
    }

    private ?string $columnBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        // where the column stands in users: the table must end the test with it in the same place (the column before it)
        $this->columnBefore = DB::selectOne("SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND ORDINAL_POSITION = (SELECT ORDINAL_POSITION - 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'appear_charger_agency')")?->c;
    }

    protected function tearDown(): void
    {
        if ($this->userId !== null) {
            DB::table('users')->where('id', $this->userId)->delete();
        }
        $after = $this->columnBefore === null ? '' : ' AFTER `' . $this->columnBefore . '`';
        DB::statement(Schema::hasColumn('users', 'appear_charger_agency')
            ? 'ALTER TABLE users MODIFY COLUMN appear_charger_agency tinyint(1) NOT NULL DEFAULT 1' . $after
            : 'ALTER TABLE users ADD COLUMN appear_charger_agency tinyint(1) NOT NULL DEFAULT 1' . $after);
        parent::tearDown();
    }

    public function test_the_feature_declares_the_column(): void
    {
        $columns = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/Database/users-columns.json')), true)['columns'];
        $this->assertSame(
            ['owner' => 'payment_gateways', 'type' => 'tinyint', 'nullable' => false, 'default' => '1'],
            array_intersect_key($columns['appear_charger_agency'], array_flip(['owner', 'type', 'nullable', 'default']))
        );
    }

    public function test_a_server_without_the_column_gets_it_back_as_every_server_has_it(): void
    {
        DB::statement('ALTER TABLE users DROP COLUMN appear_charger_agency');
        $this->assertNull($this->definition());

        (require base_path(self::MIG))->up();

        $d = $this->definition();
        $this->assertNotNull($d);
        $this->assertSame('tinyint(1)', $d->t);
        $this->assertSame('NO', $d->n);
        $this->assertSame('1', (string) $d->d);
    }

    public function test_a_server_that_has_the_column_keeps_it_and_its_values(): void
    {
        $this->userId = DB::table('users')->insertGetId(['name' => 'QA-fady-col', 'uid' => (string) random_int(10000000, 99999999), 'email' => 'col' . uniqid() . '@example.test', 'appear_charger_agency' => 0, 'created_at' => now(), 'updated_at' => now()]);

        (require base_path(self::MIG))->up();
        (require base_path(self::MIG))->up();

        $this->assertSame(0, (int) DB::table('users')->where('id', $this->userId)->value('appear_charger_agency'));
    }

    public function test_the_agent_picker_answers_on_a_server_whose_users_table_never_had_the_column(): void
    {
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $this->userId = DB::table('users')->insertGetId(['name' => 'QA-fady-picker', 'uid' => (string) random_int(10000000, 99999999), 'email' => 'pk' . uniqid() . '@example.test', 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs(User::find($this->userId));
        // the server as the charge agency alone leaves it: its migrations have run, the agencies feature's have not
        DB::statement('ALTER TABLE users DROP COLUMN appear_charger_agency');
        (require base_path(self::MIG))->up();

        $this->postJson('/api/agencies/search-agent', [])->assertOk();
    }
}
