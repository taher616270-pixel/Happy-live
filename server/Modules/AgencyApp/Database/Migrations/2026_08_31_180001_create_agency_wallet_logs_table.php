<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger for agency_wallets. Created directly at the shape wallet_logs
 * settled on after its own history (2025_12_08_144801 renamed target_id to
 * related_id; 2026_08_10_000000 added operation_uuid + the UNIQUE(operation_uuid,
 * type) idempotency backstop; 2026_08_29_020000 widened `operation` from an
 * enum to a free-form VARCHAR(32) label) instead of replaying that history —
 * see those migrations under Modules/UsersWallet/Database/Migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agency_wallet_logs')) {
            return;
        }

        Schema::create('agency_wallet_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wallet_id');
            $table->unsignedBigInteger('agency_id');
            $table->decimal('amount', 12, 2);
            $table->string('operation', 32)->default('add');
            $table->string('type');
            $table->decimal('before_amount', 12, 2);
            $table->decimal('after_amount', 12, 2);
            $table->unsignedBigInteger('related_id')->nullable();
            $table->string('operation_uuid', 64)->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'created_at'], 'idx_agency_wallet_logs_agency_created');

            // Idempotency backstop, mirroring wallet_logs_operation_uuid_type_unique:
            // a given (operation_uuid, type) is applied at most once. NULL
            // operation_uuid rows (legacy / non-idempotent writes) are exempt
            // because MySQL treats NULLs as distinct in a unique index.
            $table->unique(['operation_uuid', 'type'], 'agency_wallet_logs_operation_uuid_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_wallet_logs');
    }
};
