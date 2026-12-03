<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-08: a gateway that is open but cannot sell (no open coin package in it, or its keys or settings are not saved) is closed: it does not
 * stay open with "missing" written beside it. This migration only keeps the copy: every gateway's (id, status) goes to f_payment_gateways__status_backup
 * and the copy is counted against the table. The closing itself needs the registry of the installed gateway add-ons (what each requires), which a
 * migration may not use, so it is the upgrade task Database/UpgradeTasks/CloseTheOpenGatewaysThatCannotSell, run once right after the migrations of
 * the same install or upgrade; it marks the rows it closes in the copy. Nothing is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_coins') || ! Schema::hasColumn('payment_coins', 'status') || ! Schema::hasColumn('payment_coins', 'package_type')) {
            return;
        }

        if (! Schema::hasTable('f_payment_gateways__status_backup')) {
            Schema::create('f_payment_gateways__status_backup', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_coin_id')->unique();
                $table->tinyInteger('status')->default(0);
                $table->boolean('closed_by_migration')->default(false);
                $table->timestamps();
            });
        }

        $rows = DB::table('payment_coins')->get(['id', 'status']);
        foreach ($rows as $row) {
            DB::table('f_payment_gateways__status_backup')->insertOrIgnore(['payment_coin_id' => $row->id, 'status' => (int) $row->status, 'closed_by_migration' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (DB::table('f_payment_gateways__status_backup')->whereIn('payment_coin_id', $rows->pluck('id'))->count() !== $rows->count()) {
            throw new RuntimeException('f_payment_gateways__status_backup does not hold every gateway row: nothing was closed');
        }
    }

    /** The saved state stays in the backup table; a gateway is opened again by the admin once it can sell (the application judges that, a migration may not). */
    public function down(): void
    {
    }
};
