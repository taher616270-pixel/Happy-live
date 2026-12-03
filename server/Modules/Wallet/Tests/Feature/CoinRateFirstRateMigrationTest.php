<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Support\CoinRate;
use Tests\TestCase;

/**
 * The migration that seeds the coin price history carries its own copy of the rule that turns a held value into the first price (a migration runs with nothing but the
 * database). The copy gives, for every held value, exactly what the wallet's coin rate class gives: the same number, or the same refusal in the same words.
 */
class CoinRateFirstRateMigrationTest extends TestCase
{
    private const FILE = 'Modules/Wallet/Database/Migrations/2026_11_12_120000_create_the_coin_rate_history_table.php';

    /** @return array{0:string,1:mixed} */
    private function answer(callable $rule, mixed $held): array
    {
        try {
            return ['value', $rule($held)];
        } catch (\RuntimeException $e) {
            return ['refused', $e->getMessage()];
        }
    }

    public function test_the_migration_reads_every_held_value_as_the_coin_rate_class_does(): void
    {
        $migration = require base_path(self::FILE);
        $method = new \ReflectionMethod($migration, 'firstRate');
        $inMigration = fn (mixed $held) => $method->invoke($migration, $held);
        $inClass = fn (mixed $held) => CoinRate::firstRate($held);

        $held = [
            null, '7000', '7000.00', '7,000', ' 7000 ', '1e4', '7000.5', 10000, 7000, 7000.9, '99', '100', '99.9', '1000000000', '1000000001', '1e20', 'abc', '', ' ', '-5', '0', 'NaN', 'INF',
            [], true, new \stdClass(),
        ];
        foreach ($held as $value) {
            $this->assertSame($this->answer($inClass, $value), $this->answer($inMigration, $value), 'held: ' . var_export($value instanceof \stdClass ? 'object' : $value, true));
        }
        $this->assertSame(10000, $inMigration(null), 'a server with no price is seeded with 10,000');
        $this->assertSame(7000, $inMigration('7000.00'), 'the number the migration writes is the one it always wrote');
    }

    public function test_the_migration_names_no_class_of_the_application(): void
    {
        $text = (string) file_get_contents(base_path(self::FILE));

        $this->assertStringNotContainsString('Modules\\', $text);
        $this->assertStringNotContainsString('App\\', $text);
    }
}
