<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A charge agency is a row of `agencies` with type = 2, and until now only the agencies feature created that table: a server with the
 * payment gateways alone had nowhere to keep a charge agency (the panel pages and the agent API answered 404 and the app showed no door).
 *
 * This creates the table when it is not there, with the columns a charge agency uses and nothing of a host agency (no usd, no bd, no
 * targets). A server that already has the table (the agencies feature came first, or it is an old server) is left exactly as it is:
 * nothing is created, altered or moved, so no row is lost and no table is doubled.
 *
 * When the agencies feature is installed LATER its own migrations add these same columns without a guard, which would stop on "duplicate
 * column". So, only when this migration made the table, it records those migrations (whose whole effect is already here) as ran. Every
 * other migration of theirs (usd, bd, the owner CHECK, the triggers) still runs on this table, each with its own guard.
 */
return new class extends Migration
{
    /** the agencies feature's migrations that only create or add what the table below already has */
    private const COVERED = [
        '2023_01_03_103351_create_agencies_table',
        '2023_03_16_102956_add_fields_to_agencies',
        '2023_09_24_075035_add_agancy_manger_id_to_table_agency',
        '2023_11_28_091638_alter_agincies_table',
        '2024_04_14_101218_add-password_to_agencies',
        '2024_04_30_083300_add_column_to_agencies',
        '2025_04_27_132000_add_phone_code_to_agencies',
        '2025_05_12_101657_update_agencies_table_for_type_column',
        '2025_09_21_115155_add_country_id_to_agencies_table',
        '2025_11_17_102021_add_columns_created_by',
        '2026_08_11_110000_add_unique_app_owner_id_to_agencies_table',
    ];

    public function up(): void
    {
        if (Schema::hasTable('agencies')) {
            return;
        }

        $this->assertTheCoveredMigrationsStillExist();

        Schema::create('agencies', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->integer('type')->comment('1 = Host Agency, 2 = Shipping');
            $table->unsignedBigInteger('owner_id')->default(0);
            $table->string('name')->nullable();
            $table->string('notice')->nullable()->default('notice');
            $table->unsignedTinyInteger('status')->default(1);
            $table->string('phone')->nullable();
            $table->string('url')->nullable();
            $table->string('img')->nullable();
            $table->text('contents')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('app_owner_id')->nullable();
            $table->unsignedBigInteger('agency_manger_id')->nullable()->index();
            $table->softDeletes();
            $table->string('password')->nullable();
            $table->boolean('is_frozen')->default(false);
            $table->string('phone_code')->nullable();
            $table->unsignedInteger('country_id')->nullable()->index();
            $table->unsignedBigInteger('coins')->default(0);
            $table->unique(['app_owner_id', 'type'], 'uq_agencies_app_owner_id_type');
        });

        if (! Schema::hasTable('migrations')) {
            return;
        }
        $batch = max(1, (int) DB::table('migrations')->max('batch'));
        $already = DB::table('migrations')->whereIn('migration', self::COVERED)->pluck('migration')->all();
        foreach (array_diff(self::COVERED, $already) as $name) {
            DB::table('migrations')->insert(['migration' => $name, 'batch' => $batch]);
        }
    }

    /**
     * The names above are the other feature's files. When that feature is on this server and one of them is gone (renamed or merged), the
     * install of that feature after ours would add the same columns again and stop on "duplicate column", far from here. Stop now, naming
     * the file, before any table is made. A server without the agencies files has nothing to compare with.
     */
    private function assertTheCoveredMigrationsStillExist(): void
    {
        $dir = base_path('Modules/AgencyApp/Database/Migrations');
        if (! is_dir($dir)) {
            return;
        }
        $missing = array_values(array_filter(self::COVERED, fn (string $name): bool => ! is_file($dir . '/' . $name . '.php')));
        if ($missing !== []) {
            throw new RuntimeException('The charge agency table cannot be created: the agencies feature no longer has the migration(s) ' . implode(', ', $missing) . ' that this migration records as already applied. Update COVERED in ' . basename(__FILE__) . ' to its current names.');
        }
    }

    public function down(): void
    {
        // a table that may hold agencies and their coins is never dropped by a rollback
    }
};
