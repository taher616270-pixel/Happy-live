<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-10-21: a column nothing reads or writes is dropped. These are the ones of the banners tables:
 *
 *   home_carousels.display_discover / display_home_top / display_home_middle / display_live / display_country: the placements are rows
 *       of home_carousel_displays; the model answers these names from those rows and the five booleans were never read again
 *   home_carousels.display_at: the same placements as JSON, written by the panel and read by nothing (the model builds display_at from
 *       the displays rows)
 *   home_carousels.contents, home_carousels.duration: created in 2022 / 2023, no screen or API has a field for them
 *   banners.sort, banners.created_by, banners.updated_by: no code orders by, fills or shows them
 *   home_carousel_displays.display_type 'room': a placement no screen of the app renders and no panel screen offers any more. Only when
 *       no row holds it (a row that does is data, not ours to delete: the value stays and this step is skipped)
 *
 * Their values, when the table has rows, are copied first to home_carousels_backup_20261021 / banners_backup_20261021 (id + the columns).
 * A server where a column is already gone (one that dropped it by hand) keeps what it has: only the columns that are there are copied and
 * dropped, and a second run finds nothing to do.
 */
return new class extends Migration
{
    private const HOME_CAROUSELS = ['display_discover', 'display_home_top', 'display_home_middle', 'display_live', 'display_country', 'display_at', 'contents', 'duration'];

    private const BANNERS = ['sort', 'created_by', 'updated_by'];

    public function up(): void
    {
        if (Schema::hasTable('home_carousels')) {
            $present = $this->present('home_carousels', self::HOME_CAROUSELS);
            if ($present !== []) {
                if (DB::table('home_carousels')->exists() && ! Schema::hasTable('home_carousels_backup_20261021')) {
                    Schema::create('home_carousels_backup_20261021', fn (Blueprint $t) => $this->backupShape($t, $present));
                    DB::table('home_carousels')->orderBy('id')->select(array_merge(['id'], $present))->get()->chunk(500)
                        ->each(fn ($rows) => DB::table('home_carousels_backup_20261021')->insert($rows->map(fn ($r) => (array) $r)->all()));
                }
                Schema::table('home_carousels', fn (Blueprint $t) => $t->dropColumn($present));
            }
        }

        if (Schema::hasTable('banners')) {
            $present = $this->present('banners', self::BANNERS);
            if ($present !== []) {
                if (DB::table('banners')->exists() && ! Schema::hasTable('banners_backup_20261021')) {
                    Schema::create('banners_backup_20261021', fn (Blueprint $t) => $this->backupShape($t, $present));
                    DB::table('banners')->orderBy('id')->select(array_merge(['id'], $present))->get()->chunk(500)
                        ->each(fn ($rows) => DB::table('banners_backup_20261021')->insert($rows->map(fn ($r) => (array) $r)->all()));
                }
                Schema::table('banners', fn (Blueprint $t) => $t->dropColumn($present));
            }
        }

        if (DB::getDriverName() === 'mysql' && Schema::hasTable('home_carousel_displays') && ! DB::table('home_carousel_displays')->where('display_type', 'room')->exists()) {
            DB::statement("ALTER TABLE `home_carousel_displays` MODIFY `display_type` ENUM('discover','home_top','home_middle','live','country','in_room') NOT NULL");
        }
    }

    /** the columns come back empty, in the shape the old migrations gave them (their values, when there were rows, are in the backup tables) */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' && Schema::hasTable('home_carousel_displays')) {
            DB::statement("ALTER TABLE `home_carousel_displays` MODIFY `display_type` ENUM('discover','home_top','home_middle','live','room','country','in_room') NOT NULL");
        }

        Schema::table('home_carousels', function (Blueprint $table) {
            foreach (['display_discover', 'display_home_top', 'display_home_middle', 'display_live', 'display_country'] as $column) {
                if (! Schema::hasColumn('home_carousels', $column)) {
                    $table->boolean($column)->default(false);
                }
            }
            if (! Schema::hasColumn('home_carousels', 'display_at')) {
                $table->string('display_at')->nullable();
            }
            if (! Schema::hasColumn('home_carousels', 'contents')) {
                $table->text('contents')->nullable();
            }
            if (! Schema::hasColumn('home_carousels', 'duration')) {
                $table->unsignedBigInteger('duration')->nullable();
            }
        });

        Schema::table('banners', function (Blueprint $table) {
            if (! Schema::hasColumn('banners', 'sort')) {
                $table->integer('sort')->default(0);
            }
            if (! Schema::hasColumn('banners', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable();
            }
            if (! Schema::hasColumn('banners', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable();
            }
        });
    }

    /** @return list<string> the dead columns this server still has */
    private function present(string $table, array $columns): array
    {
        return array_values(array_filter($columns, fn (string $c) => Schema::hasColumn($table, $c)));
    }

    /** the backup table: the row's id and each dead column, as loose as the column was */
    private function backupShape(Blueprint $table, array $columns): void
    {
        $table->unsignedBigInteger('id')->primary();
        foreach ($columns as $column) {
            match ($column) {
                'display_at' => $table->string('display_at')->nullable(),
                'contents' => $table->text('contents')->nullable(),
                'created_by', 'updated_by', 'duration' => $table->unsignedBigInteger($column)->nullable(),
                'sort' => $table->integer('sort')->nullable(),
                default => $table->boolean($column)->nullable(),
            };
        }
    }
};
