<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-19: ONE source of truth for the dollar->coin conversion rates.
 * The legacy Charges-Settings rates (shipping_coins / user_coins) are removed
 * from the panel and from every code read; the Withdrawal Settings page now
 * owns the per-operation keys exclusively (no fallback chain — "مستحيل يبقى
 * فيه مكانين ياخد منهم العملة").
 *
 * This seed copies the CURRENT live values into the new keys so behaviour is
 * byte-identical after the switch:
 *   withdrawal_rate_user_to_agent <- shipping_coins
 *   withdrawal_rate_user_to_user  <- user_coins
 *   withdrawal_rate_user_to_self  <- user_coins
 *
 * If a legacy value is itself missing/empty/non-positive, the user rate falls
 * back to the one_usd_value_in_coins config (7000 on live), and the agent rate
 * falls back to the resolved user rate — a margin-neutral default, never zero.
 *
 * Idempotent: insert-if-missing only; an existing new-key row is never touched.
 * The legacy settings rows are intentionally left in place (audit trail);
 * nothing reads them anymore.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        $legacy = DB::table('settings')
            ->whereIn('key', ['shipping_coins', 'user_coins'])
            ->pluck('value', 'key');

        $configUsd = Schema::hasTable('configs')
            ? DB::table('configs')->where('name', 'one_usd_value_in_coins')->value('value')
            : null;

        $userRate  = $this->positive($legacy['user_coins'] ?? null)
            ?? $this->positive($configUsd)
            ?? '7000';
        $agentRate = $this->positive($legacy['shipping_coins'] ?? null)
            ?? $userRate;

        $values = [
            'withdrawal_rate_user_to_agent' => $agentRate,
            'withdrawal_rate_user_to_user'  => $userRate,
            'withdrawal_rate_user_to_self'  => $userRate,
        ];

        foreach ($values as $key => $value) {
            if (!DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key'        => $key,
                    'value'      => (string) $value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Cache::forget($key);
        }

        Cache::forget('all_settings');
    }

    public function down(): void
    {
        // Money settings set/adjusted by the owner are never auto-deleted on
        // rollback; the code path that reads them is what a rollback reverts.
    }

    private function positive($value): ?string
    {
        if ($value !== null && $value !== '' && is_numeric($value) && (float) $value > 0) {
            return (string) $value;
        }
        return null;
    }
};
