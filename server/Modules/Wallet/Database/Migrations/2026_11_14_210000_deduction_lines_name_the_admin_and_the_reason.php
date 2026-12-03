<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An administrator's deduction of diamonds or points must say WHO took it and WHY (the coins and the dollars already do, on the coin ledger). The diamond ledger
 * gets two nullable columns (an older line has neither), and the points, which had no line at all, get a ledger of their own: one line per deduction with the same
 * shape as the diamond ledger, the key (user_id, idempotency_key) making a repeated press one line. Nothing is dropped or rewritten; a second run does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_wallet__diamond_logs')) {
            Schema::table('f_wallet__diamond_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('f_wallet__diamond_logs', 'actor_admin_id')) {
                    $table->unsignedBigInteger('actor_admin_id')->nullable();
                }
                if (! Schema::hasColumn('f_wallet__diamond_logs', 'reason')) {
                    $table->string('reason', 255)->nullable();
                }
            });
        }

        if (! Schema::hasTable('f_wallet__points_logs')) {
            Schema::create('f_wallet__points_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('type', 32);
                $table->bigInteger('amount');
                $table->bigInteger('balance_before');
                $table->unsignedBigInteger('actor_admin_id')->nullable();
                $table->string('reason', 255)->nullable();
                $table->string('idempotency_key', 191)->charset('ascii')->collation('ascii_bin')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'idempotency_key'], 'f_wallet__points_logs_user_key_unique');
                $table->index(['user_id', 'id'], 'f_wallet__points_logs_user_id_index');
            });
        }
    }

    public function down(): void
    {
        // nothing: a ledger that holds lines is never dropped by a rollback
    }
};
