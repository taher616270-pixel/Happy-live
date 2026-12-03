<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * MySQL 8 names the columns of an information_schema select in capitals (COLUMN_DEFAULT) unless the query aliases them; MariaDB
 * (the local test server) gives them as written. The three "give the column a default" migrations read column_default / is_nullable
 * as properties, so on a client's MySQL 8 they died with "Undefined property: stdClass::$column_default".
 *
 * DB::selectOne is replaced by a fake that answers the way MySQL 8 does: a selected column without an alias comes back upper-case,
 * one with an alias comes back with the alias. On MariaDB this is the only way to see the difference.
 */
final class GiftsDefaultMigrationsReadInformationSchemaCaseFreeTest extends TestCase
{
    private const FILES = [
        '2026_10_30_000300_give_roomowner_obtain_a_default',
        '2026_11_07_120000_give_the_ledger_owner_column_a_default',
        '2026_11_07_130000_give_the_ledger_attribution_columns_a_default',
    ];

    /** MySQL 8: a selected column without an alias comes back in capitals, one with an alias as the alias */
    private function asMySql8(string $sql, array $rows): array
    {
        preg_match('/^\s*select\s+(.*?)\s+from\s/is', $sql, $m);
        $rename = [];
        foreach (explode(',', $m[1]) as $item) {
            $item = trim($item);
            if (! preg_match('/\s+as\s+\w+$/i', $item)) {
                $rename[strtolower($item)] = strtoupper($item);
            }
        }

        return array_map(function ($row) use ($rename) {
            $out = new \stdClass();
            foreach ((array) $row as $k => $v) {
                $out->{$rename[strtolower($k)] ?? $k} = $v;
            }

            return $out;
        }, $rows);
    }

    /**
     * @dataProvider files
     */
    public function test_the_migration_reads_the_columns_it_aliased(string $file): void
    {
        $manager = app('db');
        $real = $manager->connection();
        $seen = 0;
        $fake = \Mockery::mock($real)->makePartial();
        $fake->shouldReceive('selectOne')->andReturnUsing(function ($sql, $bindings = [], $useReadPdo = true) use ($real, &$seen) {
            $rows = $real->select($sql, $bindings, $useReadPdo);
            if (stripos($sql, 'information_schema.columns') !== false && stripos($sql, 'column_default') !== false) {
                $seen++;
                $rows = $this->asMySql8($sql, $rows);
            }

            return array_shift($rows);
        });
        $prop = new \ReflectionProperty($manager, 'connections');
        $prop->setAccessible(true);
        $all = $prop->getValue($manager);
        $all[$real->getName()] = $fake;
        $prop->setValue($manager, $all);
        try {
            (require base_path("Modules/Gifts/Database/Migrations/{$file}.php"))->up();
        } finally {
            $all[$real->getName()] = $real;
            $prop->setValue($manager, $all);
        }

        $this->assertGreaterThan(0, $seen, 'the migration read information_schema through the MySQL 8 shaped answer');
    }

    /** @return array<string,array{string}> */
    public static function files(): array
    {
        return array_combine(self::FILES, array_map(fn ($f) => [$f], self::FILES));
    }
}
