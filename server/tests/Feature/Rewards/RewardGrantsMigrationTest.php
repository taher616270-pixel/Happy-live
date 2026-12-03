<?php

namespace Tests\Feature\Rewards;

use App\Features\MigrationScanner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The ledger table is add-only: the scanner that guards every feature install finds nothing destructive in it, it is built twice without a
 * complaint, it touches no other table, and the columns the engine and the reports rely on are what they must be (a datetime and not a
 * timestamp, a unique name for a payment, a price and a rate that cannot lose their decimals).
 */
class RewardGrantsMigrationTest extends TestCase
{
    private const FILE = '2026_11_12_000100_create_reward_grants_table.php';

    private function migration(): string
    {
        return dirname(__DIR__, 3) . '/database/migrations/' . self::FILE;
    }

    public function test_the_scanner_finds_nothing_destructive_in_the_up_of_the_migration(): void
    {
        $up = MigrationScanner::upSource((string) file_get_contents($this->migration()));

        $this->assertNotSame('', trim($up));
        $this->assertNull(MigrationScanner::destructive($up));
        $this->assertStringNotContainsString('->change(', $up);
    }

    public function test_the_scanner_would_find_a_destructive_one_so_the_null_means_something(): void
    {
        $this->assertNotNull(MigrationScanner::destructive("Schema::table('x', fn (\$t) => \$t->dropColumn('a'));"));
        $this->assertNotNull(MigrationScanner::destructive("\$t->string('a')->change();"));
    }

    public function test_the_columns_are_the_ones_the_engine_needs(): void
    {
        $cols = collect(DB::select('SHOW COLUMNS FROM reward_grants'))->keyBy('Field');

        $this->assertSame('datetime', strtolower(explode('(', $cols['granted_at']->Type)[0]));
        $this->assertSame('datetime', strtolower(explode('(', $cols['revoked_at']->Type)[0]));
        $this->assertSame('YES', $cols['revoked_at']->Null);
        $this->assertSame('YES', $cols['ledger_key']->Null, 'an item given without a name is not unique');
        $this->assertStringStartsWith('bigint', $cols['cost_coins']->Type);
        $this->assertSame('0', (string) $cols['cost_coins']->Default);
        $this->assertSame('YES', $cols['cost_coins']->Null, 'nullable like rate_n: a row written by an older engine has no cost');
        $this->assertSame('decimal(20,6)', $cols['rate_n']->Type);
        $this->assertSame('YES', $cols['rate_n']->Null);

        $unique = collect(DB::select('SHOW INDEX FROM reward_grants'))->where('Key_name', 'reward_grants_ledger_key_unique');
        $this->assertCount(1, $unique);
        $this->assertSame('0', (string) $unique->first()->Non_unique, 'UNIQUE: this is what makes a named payment happen once');
        $this->assertSame('ledger_key', $unique->first()->Column_name);
    }

    public function test_it_runs_again_without_a_complaint_and_leaves_what_is_there(): void
    {
        $before = DB::table('reward_grants')->count();
        $migration = require $this->migration();

        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasTable('reward_grants'));
        $this->assertSame($before, DB::table('reward_grants')->count());
    }

    public function test_it_names_only_its_own_table(): void
    {
        $src = (string) file_get_contents($this->migration());

        preg_match_all("/Schema::\w+\(\s*'([\w]+)'/", $src, $m);
        $this->assertSame(['reward_grants'], array_values(array_unique($m[1])));
        $this->assertDoesNotMatchRegularExpression('/DB::|Model|App\\\\/', $src, 'a migration runs without the application code');
    }
}
