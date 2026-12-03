<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-11-09: a banner shows in two places only, the list of rooms and the list of live broadcasts. The home (top and middle) of the
 * app IS the list of rooms and a country's banners are shown there, so the rows of `home_top`, `home_middle` and `country` become
 * `rooms_list`, and the rows of the old `live` place become `live_list`; `discover` stays as data nobody serves. The waiting and the approved
 * requests of those places follow them.
 *
 * `display_type` was an ENUM of places that were each a migration to add; it is a plain string now (a place is whatever an installed feature
 * announces). Every row that is moved or removed is copied first to home_carousel_displays_backup_20261109 (with the place it moves to), and the
 * `notes` of a request to superadmin_banner_requests_backup_20261109. When a backup cannot hold every row the migration stops with an exception
 * BEFORE it changes a row. A banner that held two of the old places of one list keeps ONE row that lasts as long as the longest of them did (a row
 * with no end, or a duration of 0, beats any end), so nothing a country paid for is cut. Nothing is dropped; a second run finds nothing to do.
 * `Modules\Banners\Support\PlacesRestore` (script `Modules/Banners/Database/Scripts/restore_places_20261109.php`) puts back the rows and the notes
 * that are still as this migration left them; down() deletes nothing.
 *
 * Run it together with the features that announce the places (StripPlaces) and with the app that asks for them: until they are there nothing is
 * served in the new places.
 */
return new class extends Migration
{
    private const DISPLAYS_BACKUP = 'home_carousel_displays_backup_20261109';

    private const REQUESTS_BACKUP = 'superadmin_banner_requests_backup_20261109';

    /** old place => the list place its rows move to */
    private const MOVES = ['home_top' => 'rooms_list', 'home_middle' => 'rooms_list', 'country' => 'rooms_list', 'live' => 'live_list'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('home_carousel_displays')) {
            return;
        }

        DB::statement('ALTER TABLE `home_carousel_displays` MODIFY `display_type` VARCHAR(40) NOT NULL');
        if (! Schema::hasColumn('home_carousel_displays', 'country_booked')) {
            // set when a country manager's booking wrote the row: a row that is not one is the admin's, and a booking never shortens or rewrites it
            Schema::table('home_carousel_displays', fn (Blueprint $table) => $table->boolean('country_booked')->default(false));
        }

        // both backups first: a backup that cannot hold everything stops the migration before any row is changed
        $this->backUpTheDisplays();
        $this->backUpTheRequests();
        $this->moveTheDisplays();
        $this->moveTheRequests();
    }

    private function oldDisplays()
    {
        return DB::table('home_carousel_displays')->whereIn('display_type', array_keys(self::MOVES));
    }

    private function oldRequests()
    {
        return DB::table('superadmin_banner_requests')->whereIn('notes', array_map(fn (string $place) => 'display_' . $place, array_keys(self::MOVES)));
    }

    private function backUpTheDisplays(): void
    {
        if (! $this->oldDisplays()->exists()) {
            return;
        }

        if (! Schema::hasTable(self::DISPLAYS_BACKUP)) {
            Schema::create(self::DISPLAYS_BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->unsignedInteger('home_carousel_id');
                $table->string('display_type', 40);
                $table->string('moved_to', 40)->nullable();
                $table->timestamp('end_at')->nullable();
                $table->decimal('duration', 65, 0)->nullable();
                $table->string('duration_unit', 20)->nullable();
                $table->tinyInteger('status')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }
        $this->oldDisplays()->orderBy('id')->get()->chunk(500)->each(function ($rows) {
            DB::table('home_carousel_displays_backup_20261109')->insertOrIgnore($rows->map(fn ($r) => [
                'id' => $r->id, 'home_carousel_id' => $r->home_carousel_id, 'display_type' => $r->display_type, 'moved_to' => self::MOVES[$r->display_type],
                'end_at' => $r->end_at, 'duration' => $r->duration, 'duration_unit' => $r->duration_unit, 'status' => $r->status,
                'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
            ])->all());
        });
        if (DB::table('home_carousel_displays_backup_20261109')->whereIn('id', $this->oldDisplays()->pluck('id'))->count() !== $this->oldDisplays()->count()) {
            throw new RuntimeException('banners: the places were not moved, their rows are not all in ' . self::DISPLAYS_BACKUP);
        }
    }

    private function backUpTheRequests(): void
    {
        if (! Schema::hasTable('superadmin_banner_requests') || ! $this->oldRequests()->exists()) {
            return;
        }

        if (! Schema::hasTable(self::REQUESTS_BACKUP)) {
            Schema::create(self::REQUESTS_BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->string('notes')->nullable();
                $table->string('notes_to')->nullable();
            });
        }
        $this->oldRequests()->orderBy('id')->select('id', 'notes')->get()->chunk(500)
            ->each(fn ($rows) => DB::table('superadmin_banner_requests_backup_20261109')->insertOrIgnore($rows->map(fn ($r) => [
                'id' => $r->id, 'notes' => $r->notes, 'notes_to' => 'display_' . self::MOVES[preg_replace('/^display_/', '', $r->notes)],
            ])->all()));
        if (DB::table('superadmin_banner_requests_backup_20261109')->whereIn('id', $this->oldRequests()->pluck('id'))->count() !== $this->oldRequests()->count()) {
            throw new RuntimeException('banners: the requests were not moved, their notes are not all in ' . self::REQUESTS_BACKUP);
        }
    }

    private function moveTheDisplays(): void
    {
        foreach (array_unique(array_values(self::MOVES)) as $target) {
            $from = array_keys(array_filter(self::MOVES, fn (string $to) => $to === $target));
            $this->oldDisplays()->whereIn('display_type', $from)->pluck('home_carousel_id')->unique()->each(function ($bannerId) use ($from, $target) {
                DB::transaction(function () use ($bannerId, $from, $target) {
                    $rows = DB::table('home_carousel_displays')->where('home_carousel_id', $bannerId)->whereIn('display_type', $from)->lockForUpdate()->get();
                    if ($rows->isEmpty()) {
                        return;
                    }
                    $on = $rows->filter(fn ($r) => (int) $r->status === 1);
                    $pool = $on->isNotEmpty() ? $on : $rows;
                    // the row that lasts longest keeps its place: one with no end (no end date, or a duration of 0) beats any end
                    $keep = $pool->sortByDesc(fn ($r) => $r->end_at === null || (int) $r->duration === 0 ? PHP_INT_MAX : strtotime((string) $r->end_at))->first();

                    DB::table('home_carousel_displays')->where('home_carousel_id', $bannerId)->whereIn('display_type', $from)->where('id', '<>', $keep->id)->delete();
                    DB::table('home_carousel_displays')->where('id', $keep->id)->update(['display_type' => $target]);
                });
            });
        }
    }

    private function moveTheRequests(): void
    {
        if (! Schema::hasTable('superadmin_banner_requests')) {
            return;
        }
        foreach (self::MOVES as $from => $to) {
            $this->oldRequests()->where('notes', 'display_' . $from)->update(['notes' => 'display_' . $to]);
        }
    }

    /** nothing comes back by itself: what was moved is in the two backup tables */
    public function down(): void
    {
    }
};
