<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agencies leaves of an old admin menu: Charge Agencies sits under Agencies, the Agency Manager family and the Joined Users leaf are gone (owner 2026-08-10/15), and "Agencies" reads "Host Agencies" (2026_08_15_140000).
 *
 * It was a block of the base's AdminMenuRebuildSeeder (the repair of a menu that was already built, run on every db:seed); it belongs to the
 * feature whose rows it touches, and runs once. Idempotent: a row that is not there, or already right, is left alone. Not reversible (a data repair).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }
        $this->move('Agencies', 'charge-agencies');
        $this->retitle('charge-agencies', 'Charge Agencies');
        $this->removeFrom('Agencies', [
            'agencies/managers', 'change_agencies_manger', 'agencies-agency-manger', 'agencies-tareget-manger', 'agency-manger-users', 'manger-types',
            'users-joined-agencies',
        ]);
        $this->retitle('agencies', 'Host Agencies', 'Agencies');
    }

    public function down(): void
    {
    }

    /** Re-parents the row of a uri (wherever it sits) into the named section; one row per uri is kept. Idempotent. */
    private function move(string $sectionTitle, string $uri): void
    {
        $parent = DB::table('admin_menu')->where('title', $sectionTitle)->whereNull('uri')->first();
        if (! $parent) {
            return;
        }
        $rows = DB::table('admin_menu')->where('uri', $uri)->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return;
        }
        $keep = $rows->firstWhere('parent_id', $parent->id) ?? $rows->first();
        DB::table('admin_menu')->where('uri', $uri)->where('id', '!=', $keep->id)->delete();
        if ($keep->parent_id != $parent->id) {
            DB::table('admin_menu')->where('id', $keep->id)->update([
                'parent_id' => $parent->id,
                'order' => (int) DB::table('admin_menu')->where('parent_id', $parent->id)->max('order') + 1,
                'updated_at' => now(),
            ]);
        }
    }

    /** Removes the rows of these uris from the named section. Idempotent. */
    private function removeFrom(string $sectionTitle, array $uris): void
    {
        $parent = DB::table('admin_menu')->where('title', $sectionTitle)->whereNull('uri')->first();
        if ($parent) {
            DB::table('admin_menu')->where('parent_id', $parent->id)->whereIn('uri', $uris)->delete();
        }
    }

    /** Sets the title of a uri's row (only when it still has $from, if given). Idempotent. */
    private function retitle(string $uri, string $title, ?string $from = null): void
    {
        $q = DB::table('admin_menu')->where('uri', $uri);
        if ($from !== null) {
            $q->where('title', $from);
        }
        $q->update(['title' => $title, 'updated_at' => now()]);
    }
};
