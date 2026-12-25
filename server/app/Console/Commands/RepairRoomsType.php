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

    /** Migrations whose columns this repair guarantees, recorded as run so
     * migrate proceeds past them instead of failing on a duplicate column
     * and never reaching everything after them. */
    private const STUCK_MIGRATIONS = [
        '2024_05_19_105140_add_columns_to_rooms',
        '2025_03_10_092302_add_type_and_is_live_to_rooms',
    ];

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

        if (! Schema::hasColumn('rooms', 'is_live')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->boolean('is_live')->default(false);
            });
            $this->info('rooms.is_live repaired');
        }

        // room_description: the rename migration (room_intro ->
        // room_description) never landed on this server, so rooms/mine
        // 500s and creating a room fails on the missing column. Add it
        // idempotently and carry the old intro text over.
        if (! Schema::hasColumn('rooms', 'room_description')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->string('room_description')->nullable()->default('مرحبا بكم في غرفتي');
            });
            if (Schema::hasColumn('rooms', 'room_intro')) {
                DB::statement('UPDATE rooms SET room_description = room_intro WHERE room_description IS NULL');
            }
            $this->info('rooms.room_description repaired');
        }

        // mode: room creation writes it; guarantee it the same way.
        if (! Schema::hasColumn('rooms', 'mode')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->string('mode')->nullable();
            });
            $this->info('rooms.mode repaired');
        }

        // Every column the room list / rooms/mine select lists read: this
        // server's rooms table was built without several of them (their
        // migrations are recorded as run), so both pages 500 as soon as a
        // room exists. Guarantee each one idempotently, with the type its
        // own migration declares.
        $columns = [
            'level_id' => fn (Blueprint $t) => $t->unsignedBigInteger('level_id')->nullable(),
            'max_admin' => fn (Blueprint $t) => $t->integer('max_admin')->nullable()->default(100),
            'pin' => fn (Blueprint $t) => $t->boolean('pin')->default(false),
            'top_room' => fn (Blueprint $t) => $t->unsignedTinyInteger('top_room')->nullable()->default(0),
            'hour_hot' => fn (Blueprint $t) => $t->unsignedBigInteger('hour_hot')->nullable()->default(0),
            'target_lifetime_diamonds' => fn (Blueprint $t) => $t->unsignedBigInteger('target_lifetime_diamonds')->default(0),
            'count_room_socket' => fn (Blueprint $t) => $t->integer('count_room_socket')->nullable()->default(0),
        ];
        foreach ($columns as $column => $declare) {
            if (! Schema::hasColumn('rooms', $column)) {
                Schema::table('rooms', $declare);
                $this->info("rooms.$column repaired");
            }
        }

        // Tables the voice_rooms install migrations create but this server
        // never got (its install was refused while profile was refused):
        // entering a room reads the room rules row and 500s without the table.
        if (! Schema::hasTable('f_voice_rooms__room_rules')) {
            Schema::create('f_voice_rooms__room_rules', function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->text('rule')->nullable();
                $table->timestamps();
            });
            $this->info('f_voice_rooms__room_rules repaired');
        }
        if (! Schema::hasTable('f_voice_rooms__reports')) {
            Schema::create('f_voice_rooms__reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reporter_id');
                $table->unsignedBigInteger('reported_user_id');
                $table->unsignedBigInteger('room_id');
                $table->string('type', 32);
                $table->text('details');
                $table->string('image', 255)->nullable();
                $table->timestamps();
                $table->index(['reporter_id', 'created_at']);
                $table->index('reported_user_id');
                $table->index('room_id');
            });
            $this->info('f_voice_rooms__reports repaired');
        }

        if (Schema::hasTable('migrations')) {
            foreach (self::STUCK_MIGRATIONS as $migration) {
                if (! DB::table('migrations')->where('migration', $migration)->exists()) {
                    $batch = (int) DB::table('migrations')->max('batch') + 1;
                    DB::table('migrations')->insert([
                        'migration' => $migration,
                        'batch' => $batch,
                    ]);
                    $this->info($migration . ' recorded as run (its columns are already there)');
                }
            }
        }

        return self::SUCCESS;
    }
}
