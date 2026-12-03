<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The bag and the four store add-ons (frames, bubble, entrance, wabble) became part of the store on 2026-11-03: their app switch rows
 * switch nothing any more. The rows are copied to a file before they go, down puts them back, and a table or a row that is not there
 * is skipped, so running it twice changes nothing.
 */
return new class extends Migration {
    private const SLUGS = ['inventory', 'mall_frames', 'mall_bubble', 'mall_entrance', 'mall_wabble'];

    private const BACKUP = 'retired_switch_rows/mall_merge_2026_11_03.json';

    public function up(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('app_features')) {
            return;
        }

        $rows = DB::table('app_features')->whereIn('slug', self::SLUGS)->get()->map(fn ($row) => (array) $row)->all();
        if ($rows === []) {
            return;
        }

        Storage::disk('local')->put(self::BACKUP, json_encode($rows, JSON_UNESCAPED_UNICODE));
        DB::table('app_features')->whereIn('slug', self::SLUGS)->delete();
    }

    public function down(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('app_features') || ! Storage::disk('local')->exists(self::BACKUP)) {
            return;
        }

        foreach (json_decode(Storage::disk('local')->get(self::BACKUP), true) ?: [] as $row) {
            DB::table('app_features')->insertOrIgnore($row);
        }
    }
};
