<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * charge-switch-users (declared by the wallet) and charge-switch-hosts (declared by the agencies) are payment_gateways' now: the
 * earnings-transfer switch they gate is enforced by this feature's API. On a server that recorded them under the old owner, the record
 * moves here, so that removing the wallet or the agencies no longer takes the permission away from the charge agency.
 *
 * It re-records and nothing else: no permission row, grant or role changes. Safe to run any number of times.
 */
return new class extends Migration {
    private const MOVED = [
        'charge-switch-users' => 'wallet',
        'charge-switch-hosts' => 'agencies',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }
        foreach (self::MOVED as $key => $from) {
            $old = DB::table('feature_panel_rows')->where(['feature_slug' => $from, 'kind' => 'permission', 'ref_key' => $key])->first();
            if ($old === null) {
                continue;
            }
            DB::table('feature_panel_rows')->updateOrInsert(
                ['feature_slug' => 'payment_gateways', 'kind' => 'permission', 'ref_key' => $key],
                ['ref_id' => $old->ref_id, 'created_at' => $old->created_at ?? now()],
            );
            DB::table('feature_panel_rows')->where(['feature_slug' => $from, 'kind' => 'permission', 'ref_key' => $key])->delete();
        }
    }

    public function down(): void
    {
        // a record only: the permission and its grants were never touched
    }
};
