<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** On this server the rooms table already has total_diamond but the migration
 * that adds it (2024_05_19_105140_add_columns_to_rooms) is not recorded as
 * run, so every migrate fails on the duplicate column and never reaches the
 * later migrations that add rooms.type; the room list and the profile both
 * fail on the missing type. Add the missing columns idempotently and record
 * that one migration as run once its columns are all there, so migrate can
 * proceed past it. Runs before migrate (SyncingMigrateCommand) and from the
 * feature-install script; safe to run on every boot. */
class RepairRoomsType extends Command
{
    protected $signature = 'rooms:repair-type';

    protected $description = 'Repair the rooms columns and the stuck add_columns_to_rooms migration';

    private const STUCK_MIGRATION = '2024_05_19_105140_add_columns_to_rooms';

    public function handle(): int
    {
        if (! Schema::hasTable('rooms')) {
            $this->info('rooms table not there yet, nothing to repair');

            return self::SUCCESS;
        }

        foreach (['total_diamond', 'level', 'exp'] as $column) {
            if (! Schema::hasColumn('rooms', $column)) {
                Schema::table('rooms', function (Blueprint $table) use ($column) {
                    $table->integer($column)->nullable();
                });
                $this->info("rooms.$column repaired");
            }
        }

        if (! Schema::hasColumn('rooms', 'type')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->string('type', 20)->default('audio');
            });
            $this->info('rooms.type repaired');
        } else {
            $this->info('rooms.type already there');
        }

        if (Schema::hasTable('migrations')
            && ! DB::table('migrations')->where('migration', self::STUCK_MIGRATION)->exists()) {
            $batch = (int) DB::table('migrations')->max('batch') + 1;
            DB::table('migrations')->insert([
                'migration' => self::STUCK_MIGRATION,
                'batch' => $batch,
            ]);
            $this->info(self::STUCK_MIGRATION . ' recorded as run (its columns are already there)');
        }

        return self::SUCCESS;
    }
}
