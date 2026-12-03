<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Makes `music`.`url` unique.
 *
 * A track is registered by POST /api/v1/music/create, which writes the object
 * NAME the app was handed by /generate-upload-link straight into music.url.
 * The column was created as TEXT with no index (2025_02_09_083604, line 17),
 * so the same object name could be registered any number of times, by any
 * number of different users - there was nothing in the schema saying a stored
 * object belongs to one track row.
 *
 * TEXT cannot carry a unique index in MySQL/MariaDB without a prefix length,
 * so the column is narrowed to VARCHAR(255) first. That is not a new limit on
 * the data: MusicController::store() already validates the value with
 * 'max:255', and UploadObjectName::isSafeReference() refuses anything longer
 * than 255 outright, so no value that can reach the column today exceeds it.
 *
 * Measured on the live schema before writing this (2026-09-14):
 *   url  text  key=''   - no index of any kind
 *   InnoDB / Dynamic / utf8mb4_unicode_ci  ->  a 255-char utf8mb4 unique index
 *   is 1020 bytes, inside the 3072-byte prefix limit.
 *
 * user_id is deliberately NOT touched: it already exists (created in the same
 * 2025_02_09 migration, line 16), is written from $request->user()->id in
 * MusicService::create(), and is indexed by 2026_05_17_120001. Adding a
 * foreign key to `users` is a separate decision - the withdrawal system shows
 * what an FK on `users` costs here - and is left to the owner.
 *
 * Idempotent: re-running finds the index already present and returns.
 */
return new class extends Migration
{
    private const INDEX = 'music_url_unique';

    public function up(): void
    {
        if (!Schema::hasTable('music') || !Schema::hasColumn('music', 'url')) {
            return;
        }

        if ($this->indexExists()) {
            return;
        }

        // Verify the data actually fits the constraint before altering the
        // structure. Both of these are refusals to proceed, never repairs:
        // truncating a URL breaks the track it points at, and deleting a
        // duplicate row deletes a user's saved music. Either finding is a
        // schema change that needs the owner, so the migration steps aside and
        // the deployment carries on with the column as it is.
        $tooLong = DB::table('music')->whereRaw('CHAR_LENGTH(url) > 255')->count();
        if ($tooLong > 0) {
            Log::warning('[music.url unique] skipped: ' . $tooLong . ' row(s) exceed 255 chars; needs manual review.');
            return;
        }

        $duplicated = DB::table('music')
            ->select('url')
            ->groupBy('url')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($duplicated > 0) {
            Log::warning('[music.url unique] skipped: ' . $duplicated . ' duplicated url value(s); needs manual dedupe.');
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            // Raw DDL: doctrine/dbal is not installed, so ->change() is
            // unavailable on this Laravel 10 install.
            DB::statement('ALTER TABLE `music` MODIFY `url` VARCHAR(255) NOT NULL');
        }

        Schema::table('music', function ($table) {
            $table->unique('url', self::INDEX);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('music') || !$this->indexExists()) {
            return;
        }

        Schema::table('music', function ($table) {
            $table->dropUnique(self::INDEX);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `music` MODIFY `url` TEXT NOT NULL');
        }
    }

    private function indexExists(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        return DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'music')
            ->where('INDEX_NAME', self::INDEX)
            ->exists();
    }
};
