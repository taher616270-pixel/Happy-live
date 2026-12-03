<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The Google Pay gateway no longer asks a middle server whether a purchase is real: the server asks Google itself with the customer's own service account.
 * The two settings that named that middle server are removed (their rows only; nothing else is touched). What was stored is written to the log first: the
 * address as it was, and for the server key only that one was set (the key itself is never written anywhere). Safe to run any number of times.
 * down() puts nothing back: the old values are in the log of the run.
 */
return new class extends Migration
{
    private const KEYS = ['google_pay_payment_url', 'google_pay_node_server_name'];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $rows = DB::table('settings')->whereIn('key', self::KEYS)->get(['key', 'value']);
        if ($rows->isEmpty()) {
            return;
        }

        foreach ($rows as $row) {
            Log::info('Google Pay middle server setting removed', [
                'key' => $row->key,
                'value' => $row->key === 'google_pay_node_server_name' ? ((string) $row->value !== '' ? '(was set; not logged)' : '(empty)') : $row->value,
            ]);
        }

        DB::table('settings')->whereIn('key', self::KEYS)->delete();

        DB::afterCommit(function () {
            Cache::forget('all_settings');
        });
    }

    public function down(): void
    {
        // nothing to put back: the gateway reads its Service Account and Package name now
    }
};
