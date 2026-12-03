<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The follow-up migration on a clean install: no backup table of the store, no column. The column comes back on every row as ON. The test drops and
 * adds a column (DDL commits), so it cannot run inside a rolled-back transaction: the trait puts back the rows it wrote and the finally puts the
 * column and the store's backup table back the way they were. (Case P2 of the money review, as written there.)
 */
final class EntranceSwitchCleanInstallTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;

    private const MIGRATION = 'Modules/Gifts/Database/Migrations/2026_11_15_110000_bring_back_the_entrance_switch_of_user_settings.php';

    public function test_p2_clean_install_adds_the_column_on_every_row_as_on(): void
    {
        $backup = 'f_mall__user_settings_entrance_backup_20261107';
        $hold = $backup . '_ysfhold';
        if (Schema::hasTable($backup)) {
            DB::statement("RENAME TABLE `{$backup}` TO `{$hold}`");
        }
        if (! Schema::hasColumn('user_settings', 'show_entrance')) {
            DB::statement('ALTER TABLE `user_settings` ADD COLUMN `show_entrance` tinyint(1) DEFAULT 1');
        }
        try {
            User::factory()->create();
            if (Schema::hasColumn('user_settings', 'show_entrance')) {
                DB::statement('ALTER TABLE `user_settings` DROP COLUMN `show_entrance`');
            }
            (require base_path(self::MIGRATION))->up();
            $this->assertTrue(Schema::hasColumn('user_settings', 'show_entrance'));
            $this->assertSame(0, DB::table('user_settings')->whereRaw('NOT (show_entrance <=> 1)')->count(), 'every row reads ON');
        } finally {
            if (! Schema::hasColumn('user_settings', 'show_entrance')) {
                DB::statement('ALTER TABLE `user_settings` ADD COLUMN `show_entrance` tinyint(1) DEFAULT 1');
            }
            if (Schema::hasTable($hold)) {
                DB::statement("RENAME TABLE `{$hold}` TO `{$backup}`");
            }
        }
    }
}
