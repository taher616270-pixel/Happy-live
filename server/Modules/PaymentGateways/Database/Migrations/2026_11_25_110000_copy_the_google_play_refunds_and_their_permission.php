<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The refunds page moved from the Google Play add-on to this feature (every gateway has refunds now). Two things come with it, both safe to run any number of times:
 * (1) the rows of the old Google table (f_payment_google_play__refunds, which stays where it is, untouched) are copied into f_payment_gateways__refunds as gateway
 * google_pay, once each (the new dedupe_key is unique and the insert ignores a row that is there); (2) the permission payment_gateways.browse-refunds is planted when
 * missing and given to every role that holds payment_google_play.browse-refunds, so the staff who saw the old page see the new one.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->copyRows();
        $this->copyPermission();
    }

    private function copyRows(): void
    {
        if (! Schema::hasTable('f_payment_google_play__refunds') || ! Schema::hasTable('f_payment_gateways__refunds')) {
            return;
        }

        DB::table('f_payment_google_play__refunds')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $old) {
                DB::table('f_payment_gateways__refunds')->insertOrIgnore([
                    'dedupe_key' => hash('sha256', 'google_pay' . "\0" . trim((string) $old->purchase_token) . "\0" . (string) ($old->order_id ?? '')),
                    'gateway' => 'google_pay',
                    'token_hash' => $old->token_hash,
                    'reference' => $old->purchase_token,
                    'event' => null,
                    'order_id' => $old->order_id,
                    'coin_log_id' => $old->coin_log_id,
                    'user_id' => $old->user_id,
                    'coins' => $old->coins,
                    'usd' => $old->usd,
                    'balance_at_record' => $old->balance_at_record,
                    'was_test' => $old->was_test,
                    'voided_at' => $old->voided_at,
                    'voided_reason' => $old->voided_reason,
                    'voided_source' => $old->voided_source,
                    'refund_type' => $old->refund_type,
                    'received_by' => $old->received_by,
                    'seen_at' => $old->seen_at,
                    'confirmed_at' => $old->confirmed_at,
                    'created_at' => $old->created_at,
                    'updated_at' => $old->updated_at,
                ]);
            }
        });
    }

    private function copyPermission(): void
    {
        foreach (['admin_permissions', 'admin_role_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        DB::table('admin_permissions')->updateOrInsert(
            ['slug' => 'payment_gateways.browse-refunds'],
            ['name' => 'See the payment refunds', 'category' => 'Charging', 'created_at' => now(), 'updated_at' => now()]
        );
        $new = DB::table('admin_permissions')->where('slug', 'payment_gateways.browse-refunds')->value('id');
        $old = DB::table('admin_permissions')->where('slug', 'payment_google_play.browse-refunds')->value('id');
        if ($old !== null) {
            foreach (DB::table('admin_role_permissions')->where('permission_id', $old)->pluck('role_id') as $roleId) {
                DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $new], ['created_at' => now(), 'updated_at' => now()]);
            }
        }

        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }

    /** The rows and the grants stay: the page and the roles use them now, and a rollback must not take a grant away. */
    public function down(): void
    {
    }
};
