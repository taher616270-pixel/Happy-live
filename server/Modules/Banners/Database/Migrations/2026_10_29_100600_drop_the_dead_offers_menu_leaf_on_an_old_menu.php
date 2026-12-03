<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Offers page is dead (#399, owner 2026-10-01): its menu row goes from Content and Banners & Splash on a menu built before.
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
        $this->removeFrom('Content', ['offers']);
        $this->removeFrom('Banners & Splash', ['offers']);
    }

    public function down(): void
    {
    }

    /** Removes the rows of these uris from the named section. Idempotent. */
    private function removeFrom(string $sectionTitle, array $uris): void
    {
        $parent = DB::table('admin_menu')->where('title', $sectionTitle)->whereNull('uri')->first();
        if ($parent) {
            DB::table('admin_menu')->where('parent_id', $parent->id)->whereIn('uri', $uris)->delete();
        }
    }
};
