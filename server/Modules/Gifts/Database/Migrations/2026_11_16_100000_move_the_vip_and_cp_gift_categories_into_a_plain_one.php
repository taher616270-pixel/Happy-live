<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-11-16: the gifts box has no VIP section and no CP section. A gift asks for a vip level on itself (`gifts.vip_level`), whatever
 * section it sits in, and every gift is a CP gift. The two category kinds (`gift_categories.type` = 'vip' / 'cp') are gone from the code, so
 * every gift of such a category moves into ONE plain category and the two kinds of row are removed.
 *
 * The plain category is the first 'normal' one in the panel order (sort, then id). A database with none keeps the lowest-id vip/cp row,
 * turned into a 'normal' one, and the others move into it. The gift's own `type` goes back to the ordinary one (1), what
 * Gift::syncTypeToCategory gives a gift that leaves an owned category. Nothing of a gift, a price, a vip level or a bag row changes
 * besides its category and type; the categories and the moved gifts are saved first (f_gifts__vip_cp_*_backup_20261116) and down() puts them
 * back. The category each gift went to is written to the log (channel default, "gifts: vip/cp categories moved").
 */
return new class extends Migration
{
    private const CATEGORIES_BACKUP = 'f_gifts__vip_cp_categories_backup_20261116';

    private const GIFTS_BACKUP = 'f_gifts__vip_cp_gifts_backup_20261116';

    public function up(): void
    {
        if (! Schema::hasTable('gift_categories') || ! Schema::hasTable('gifts')) {
            return;
        }

        if (! Schema::hasTable(self::CATEGORIES_BACKUP)) {
            Schema::create(self::CATEGORIES_BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->json('row');
            });
        }
        if (! Schema::hasTable(self::GIFTS_BACKUP)) {
            Schema::create(self::GIFTS_BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('gift_id')->primary();
                $table->unsignedBigInteger('category_id')->nullable();
                $table->unsignedInteger('type')->nullable();
            });
        }

        $old = DB::table('gift_categories')->whereIn('type', ['vip', 'cp'])->orderBy('id')->get();
        if ($old->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($old) {
            foreach ($old as $row) {
                DB::table(self::CATEGORIES_BACKUP)->insertOrIgnore(['id' => $row->id, 'row' => json_encode($row)]);
            }

            $oldIds = $old->pluck('id')->all();
            $target = DB::table('gift_categories')->where('type', 'normal')->orderByRaw('ISNULL(`sort`), `sort` ASC')->orderBy('id')->value('id');
            if ($target === null) {
                $target = $oldIds[0];
                DB::table('gift_categories')->where('id', $target)->update(['type' => 'normal']);
            }

            $gifts = DB::table('gifts')->whereIn('gift_category_id', $oldIds)->where('gift_category_id', '!=', $target)->get(['id', 'gift_category_id', 'type']);
            foreach ($gifts as $gift) {
                DB::table(self::GIFTS_BACKUP)->insertOrIgnore(['gift_id' => $gift->id, 'category_id' => $gift->gift_category_id, 'type' => $gift->type]);
            }
            if ($gifts->isNotEmpty()) {
                DB::table('gifts')->whereIn('id', $gifts->pluck('id')->all())->update(['gift_category_id' => $target, 'type' => 1]);
            }

            // a gift left in the kept row (the fallback above) is a plain gift now too
            DB::table('gifts')->where('gift_category_id', $target)->whereIn('type', [9, 10])->update(['type' => 1]);

            DB::table('gift_categories')->whereIn('id', $oldIds)->where('id', '!=', $target)->delete();

            Log::info('gifts: vip/cp categories moved', ['target_category' => $target, 'removed_categories' => array_values(array_diff($oldIds, [$target])), 'moved_gifts' => $gifts->count()]);
        });

        $this->flush();
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::CATEGORIES_BACKUP)) {
            return;
        }

        foreach (DB::table(self::CATEGORIES_BACKUP)->get() as $saved) {
            $row = (array) json_decode($saved->row, true);
            if (! DB::table('gift_categories')->where('id', $saved->id)->exists()) {
                DB::table('gift_categories')->insert($row);
            } else {
                DB::table('gift_categories')->where('id', $saved->id)->update(['type' => $row['type']]);
            }
        }
        if (Schema::hasTable(self::GIFTS_BACKUP)) {
            foreach (DB::table(self::GIFTS_BACKUP)->get() as $saved) {
                DB::table('gifts')->where('id', $saved->gift_id)->update(['gift_category_id' => $saved->category_id, 'type' => $saved->type]);
            }
        }

        $this->flush();
    }

    private function flush(): void
    {
        try {
            \App\Support\TaggedCache::flush(['gifts']);
        } catch (\Throwable) {
            // a cache that cannot be flushed is rebuilt by its own expiry; the stamp below is what reaches the phones
        }
        settings()->set('gifts_update_at', time());
    }
};
