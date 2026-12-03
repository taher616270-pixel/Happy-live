<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-19: the payment gateways and payment-with-method leaves left the Charging section of the sidebar (routes and controllers untouched).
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
        $this->drop(['payment-gateways', 'payment-with-method']);
    }

    public function down(): void
    {
    }

    /** Deletes the rows of these uris wherever they are, with the roles bound to them. Idempotent. */
    private function drop(array $uris): void
    {
        $ids = DB::table('admin_menu')->whereIn('uri', $uris)->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
            DB::table('admin_menu')->whereIn('id', $ids)->delete();
        }
    }
};
