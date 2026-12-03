<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The charging agency withdraws inside the payment gateways feature now (owner 2026-11-18), not through the withdrawal add-on. The requests it made there
 * (kind shipping_agency) are COPIED here, whatever their state, with the id they had kept in legacy_request_id (unique: a second run copies nothing new). Nothing
 * is touched in the old table and no hold is made or changed: a pending request keeps the coins it already holds in agencies.pending_coins, and the admin settles
 * it from the new screen. Without the old table (a server that never had the add-on) there is nothing to copy.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_withdrawal__requests') || ! Schema::hasTable('f_payment_gateways__agency_withdraw_requests')) {
            return;
        }

        DB::table('f_withdrawal__requests')->where('kind_key', 'shipping_agency')->orderBy('id')->chunkById(200, function ($rows) {
            $copy = [];
            foreach ($rows as $r) {
                $copy[] = [
                    'agency_id' => (int) $r->source_id,
                    'requester_id' => (int) $r->requester_id,
                    // the old method was the add-on's; the name it had then is what the admin and the agent see
                    'method_id' => 0,
                    'method_name' => mb_substr((string) $r->method_name, 0, 80),
                    'coins' => (int) round((float) $r->gross),
                    'rate' => $r->rate,
                    'usd' => $r->payout,
                    'fee_percent' => $r->fee_percent,
                    'fee' => $r->fee,
                    'net' => $r->net,
                    'fields' => $r->fields,
                    'status' => in_array($r->status, ['pending', 'approved', 'rejected'], true) ? $r->status : 'pending',
                    'reject_reason' => $r->reject_reason === null ? null : mb_substr((string) $r->reject_reason, 0, 255),
                    'decided_by' => $r->decided_by,
                    'decided_at' => $r->decided_at,
                    'idempotency_key' => $r->idempotency_key === null ? null : substr((string) $r->idempotency_key, 0, 80),
                    'legacy_request_id' => (int) $r->id,
                    'created_at' => $r->created_at,
                    'updated_at' => $r->updated_at,
                ];
            }
            DB::table('f_payment_gateways__agency_withdraw_requests')->insertOrIgnore($copy);
        });
    }

    /** the copies are the agents' requests: a rollback drops nothing */
    public function down(): void
    {
    }
};
