<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Owner decision 2026-11-11: the user diamond (the diamonds an ordinary user receives from gifts, exchangeable for coins) is a currency of
 * the wallet, shown in the wallet for every user. Two things make that independent of any other feature:
 *  - users.exchange_diamonds exists even when no other feature that declares it is installed (a server that has it keeps it as it is; the
 *    definition is the one every server ends up with, see the converge migration that made it a bigint);
 *  - f_wallet__diamond_logs, the ledger of this currency: one line per movement, the key (user_id, idempotency_key) makes a repeated
 *    credit a no-op. `legacy_id` is the id of the line in the older ledger it was copied from (the next migration copies the lines classified as this currency; nothing is moved or dropped).
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(['exchange_diamonds' => 'bigint(20) NOT NULL DEFAULT 0']);

        if (Schema::hasTable('f_wallet__diamond_logs')) {
            return;
        }

        Schema::create('f_wallet__diamond_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type', 32);
            $table->bigInteger('amount');
            $table->bigInteger('balance_before');
            $table->bigInteger('coins')->nullable();
            $table->unsignedBigInteger('from_user_id')->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique('f_wallet__diamond_logs_legacy_id_unique');
            $table->string('idempotency_key', 191)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'f_wallet__diamond_logs_user_key_unique');
            $table->index(['user_id', 'id'], 'f_wallet__diamond_logs_user_id_index');
        });
    }

    public function down(): void
    {
        // nothing: a ledger and a balance that hold data are never dropped by a rollback
    }
};
