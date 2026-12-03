<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-11-10: the dollar wallet is part of the wallet, the add-on wallet_dollars is gone. A server that had it has an
 * app_features row 'wallet_dollars' (and the module switched on in modules_statuses.json) that nothing reads any more. This migration only keeps the
 * copy: that row goes to f_wallet__app_features_backup. Closing the row and switching the folder's entry off needs the install's switch file, which a
 * migration may not use, so it is the upgrade task Database/UpgradeTasks/CloseTheRetiredDollarWalletSwitch, run once right after the migrations of
 * the same upgrade; it marks the row it closed in the copy. No dollar table is touched and nothing is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_wallet__app_features_backup')) {
            Schema::create('f_wallet__app_features_backup', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('name')->nullable();
                $table->tinyInteger('status')->default(0);
                $table->boolean('closed_by_upgrade')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('app_features') || ! Schema::hasColumn('app_features', 'slug') || ! Schema::hasColumn('app_features', 'status')) {
            return;
        }

        $row = DB::table('app_features')->where('slug', 'wallet_dollars')->first();
        if ($row === null) {
            return;
        }

        DB::table('f_wallet__app_features_backup')->insertOrIgnore([
            'slug' => 'wallet_dollars',
            'name' => $row->name ?? null,
            'status' => (int) $row->status,
            'closed_by_upgrade' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (! DB::table('f_wallet__app_features_backup')->where('slug', 'wallet_dollars')->exists()) {
            throw new RuntimeException('f_wallet__app_features_backup does not hold the wallet_dollars row: nothing was closed');
        }
    }

    /** The saved state stays in the backup table; the owner opens the row again by hand if ever wanted (nothing reads it). */
    public function down(): void
    {
    }
};
