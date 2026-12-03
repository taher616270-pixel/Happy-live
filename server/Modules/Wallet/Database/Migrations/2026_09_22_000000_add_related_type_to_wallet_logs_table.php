<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `related_id` was a pointer with no target table.
 *
 * A transfer to a user and a transfer to a shipping agency are both written as
 * type='user_transaction', operation='subtract', and both store a bare integer
 * in `related_id`. `users` and `agencies` have independent auto-increments, so
 * id 5 exists in both — the reader resolved it through User either way and
 * named a bystander on a customer's money screen (a client's wallet_logs,
 * 2026-09-15: paid agencies#5, displayed users#5).
 *
 * This column is the missing half of the pointer. It is nullable because
 * existing rows genuinely do not know what they point at; `wallet:backfill-
 * related-type` recovers that from the `charges` table per client, and until a
 * row is backfilled the reader shows no name rather than the wrong one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wallet_logs') || Schema::hasColumn('wallet_logs', 'related_type')) {
            return;
        }

        Schema::table('wallet_logs', function (Blueprint $table) {
            $table->string('related_type', 16)->nullable()->after('related_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('wallet_logs') || !Schema::hasColumn('wallet_logs', 'related_type')) {
            return;
        }

        Schema::table('wallet_logs', function (Blueprint $table) {
            $table->dropColumn('related_type');
        });
    }
};
