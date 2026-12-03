<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-19: only Charge Details and Recharge Center stay in the Charging section (the rest leave the sidebar); the Commissions page is dead (#399); Admin Payments Log and Negative Balance Fix are the names of the two withdrawals leaves (2026_08_19_190000).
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
        $this->drop(['charges', 'charge_values', 'charges-settings', 'user-charges']);
        $this->removeFrom('Coins & Wallets', ['commissions']);
        $this->retitle('withdrawals-log', 'Admin Payments Log', 'Withdrawals Log');
        $this->retitle('reset-balance', 'Negative Balance Fix', 'Reset Balance');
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
