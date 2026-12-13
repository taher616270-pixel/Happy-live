<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-31: a host agency's commission never had a wallet of its own
 * before this. Agency::getSalaryAttribute() used to read
 * wallet_available_by_user($owner) — the OWNER's personal users_wallets row —
 * so the money lived with whoever currently held the owner seat, not with the
 * agency. Owner's decision: the agency wallet and the owner's personal wallet
 * are two separate places, never linked.
 *
 * This migration is schema only, mirroring users_wallets column-for-column
 * (Modules/UsersWallet/Database/Migrations/2025_11_30_084853_create_wallets_table.php)
 * on agency_id instead of user_id. See AgencyWalletHelper for the primitives
 * and Agency::getSalaryAttribute() for the read wiring — both now live
 * (2026-08-31) — and 2026_08_31_210000_migrate_agency_wallet_balances_from_owner_wallets.php
 * for the one-time move of existing balances out of the owner's wallet.
 *
 * `agencies` is shared between host agencies (type=1) and shipping agencies
 * (type=2) via that one column; this wallet is host-agency money only. This
 * table carries no type column of its own — AgencyWalletHelper enforces
 * type=1 before ever creating a row here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agency_wallets')) {
            return;
        }

        Schema::create('agency_wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agency_id')->unique();
            $table->decimal('balance', 12, 2)->default(0);
            $table->decimal('cut_amount', 12, 2)->default(0);
            $table->decimal('pending_amount', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_wallets');
    }
};
