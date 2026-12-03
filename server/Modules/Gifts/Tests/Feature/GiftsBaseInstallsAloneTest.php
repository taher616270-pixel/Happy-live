<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The base installs without the gifts (BaseMigratesAloneTest runs the whole migrate with every module off): what keeps that true is
 * pinned here. The old view over gift_logs (two migrations) belongs to the gifts; the shared index migrations skip a table
 * that is not there; and the gifts' own "ensure the indexes" migration brings back what they skipped when the gifts are installed
 * on a base that already ran them.
 */
final class GiftsBaseInstallsAloneTest extends TestCase
{
    public function test_the_view_that_reads_gift_logs_is_created_by_the_gifts_not_the_base(): void
    {
        $views = glob(base_path('Modules/Gifts/Database/Migrations/*_view*.php'));
        $this->assertCount(2, $views, 'the migration that creates the view and the one that rebuilds it');
        foreach ($views as $file) {
            $this->assertFileDoesNotExist(base_path('database/migrations/' . basename($file)));
        }
    }

    public function test_the_shared_index_migrations_skip_a_gift_table_that_is_not_there(): void
    {
        foreach ([
            '2025_05_06_134100_add_indexes_to_optimize_queries', '2026_04_28_100000_fix_missing_and_duplicate_indexes',
            '2026_05_10_114100_add_missing_performance_indexes', '2026_08_31_190000_purge_dead_schema_batch_b',
        ] as $name) {
            $src = (string) file_get_contents(base_path("Modules/Gifts/Database/Replays/{$name}.php"));
            $this->assertMatchesRegularExpression("/hasTable\('(gift_logs|gifts|fair_luck_wallets|fair_luck_wallet_histories)'\)/", $src, $name);
        }
    }

    public function test_the_ensure_migration_brings_back_a_missing_gift_log_index(): void
    {
        $listed = (string) file_get_contents(base_path('Modules/Gifts/Database/Migrations/2026_10_20_120000_ensure_the_gifts_indexes.php'));
        $pick = collect(Schema::getIndexes('gift_logs'))->first(fn ($i) => ! $i['primary'] && ! $i['unique'] && str_contains($listed, "'" . $i['name'] . "'") && ! str_ends_with((string) $i['name'], '_foreign'));
        $this->assertNotNull($pick, 'gift_logs has no index the ensure migration knows');
        $name = (string) $pick['name'];
        $columns = $pick['columns'];
        $has = fn (): bool => collect(Schema::getIndexes('gift_logs'))->contains(fn ($i) => strtolower((string) $i['name']) === strtolower($name));

        Schema::table('gift_logs', fn ($t) => $t->dropIndex($name));
        $this->assertFalse($has());
        try {
            (require base_path('Modules/Gifts/Database/Migrations/2026_10_20_120000_ensure_the_gifts_indexes.php'))->up();
            $this->assertTrue($has(), 'the ensure migration must add the missing index ' . $name);
        } finally {
            if (! $has()) {
                Schema::table('gift_logs', fn ($t) => $t->index($columns, $name));
            }
        }
    }
}
