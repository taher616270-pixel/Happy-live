<?php

namespace Modules\GamesUtd\Tests\Feature\Studio;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that adds the settling columns is safe on both kinds of server: one whose tables already have the
 * columns is left untouched, and one without them gets them.
 */
final class HeldResolutionMigrationIsSafeTest extends TestCase
{
    private const FILE = 'Modules/GamesUtd/Database/Migrations/2026_12_03_130000_add_the_held_resolution_and_the_app_session_to_the_studio_tables.php';

    private const COLUMNS = [
        'f_games_utd__wave_flows' => ['resolved_by', 'resolved_at', 'note'],
        'f_games_utd__wave_sessions' => ['app_token_id'],
    ];

    private function migration(): object
    {
        return require base_path(self::FILE);
    }

    /** @return array<string, array{type_name: string, type: string, nullable: bool}> */
    private function shape(): array
    {
        $out = [];
        foreach (self::COLUMNS as $table => $columns) {
            foreach (Schema::getColumns($table) as $column) {
                if (in_array($column['name'], $columns, true)) {
                    $out[$table . '.' . $column['name']] = [
                        'type_name' => strtolower((string) $column['type_name']),
                        'type' => strtolower((string) $column['type']),
                        'nullable' => (bool) $column['nullable'],
                    ];
                }
            }
        }
        ksort($out);

        return $out;
    }

    public function test_the_migration_is_quiet_where_the_columns_exist_and_adds_them_where_they_do_not(): void
    {
        $this->migration()->up();
        $before = $this->shape();
        $this->assertCount(4, $before, 'the four columns are on the tables');

        $this->migration()->up();
        $this->assertSame($before, $this->shape(), 'a table that already has the columns is not changed and raises nothing');

        try {
            foreach (self::COLUMNS as $table => $columns) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
            }
            $this->assertSame([], $this->shape(), 'the columns are gone');

            $this->migration()->up();
            $this->assertSame($before, $this->shape(), 'the columns come back with the same type and the same nullable');
        } finally {
            $this->migration()->up();
        }
    }
}
