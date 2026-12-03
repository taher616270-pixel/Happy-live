<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TYPES = ['sky_pay', 'apple_pay', 'paytabs', 'zinipay', 'fawry', 'paymob', 'utd_fawry', 'utd_paymob', 'huawei_pay'];

    private const SETTING_KEYS = [
        'is_sky_pay_active', 'is_apple_pay_active', 'is_paytabs_active', 'is_zinipay_active', 'is_fawry_active', 'is_paymob_active',
        'paytabs_server_key', 'paysky_api_key', 'zinipay_api_key', 'zinipay_url',
    ];

    private function backupPath(): string
    {
        return storage_path('app/backups/retired_payment_gateways.json');
    }

    public function up(): void
    {
        if (! Schema::hasTable('payment_coins')) {
            return;
        }

        $gateways = DB::table('payment_coins')->where(fn ($q) => $q->whereIn('type', self::TYPES)->orWhere('photo', 'images/paymob.png'))->get();
        $ids = $gateways->pluck('id')->all();
        $settings = Schema::hasTable('settings')
            ? DB::table('settings')->where(fn ($q) => $q->whereIn('key', self::SETTING_KEYS)->orWhere(fn ($q) => $q->where('type', 'payment')->whereIn('item_id', $ids)))->get()
            : collect();
        $packs = Schema::hasTable('coins') ? DB::table('coins')->whereIn('payment_gateway_id', $ids)->get() : collect();

        if ($gateways->isEmpty() && $settings->isEmpty()) {
            return;
        }

        File::ensureDirectoryExists(dirname($this->backupPath()));
        $saved = File::put($this->backupPath(), json_encode([
            'payment_coins' => $gateways->map(fn ($r) => (array) $r)->all(),
            'coins' => $packs->map(fn ($r) => (array) $r)->all(),
            'settings' => $settings->map(fn ($r) => (array) $r)->all(),
        ], JSON_UNESCAPED_UNICODE));
        if ($saved === false) {
            throw new RuntimeException('the backup of the retired payment gateways was not written; nothing was removed');
        }

        DB::transaction(function () use ($ids, $settings, $packs) {
            if ($settings->isNotEmpty()) {
                DB::table('settings')->whereIn('id', $settings->pluck('id')->all())->delete();
            }

            if ($ids === []) {
                return;
            }

            if ($packs->isNotEmpty()) {
                $used = Schema::hasTable('coin_logs') && Schema::hasColumn('coin_logs', 'coin_id')
                    ? DB::table('coin_logs')->whereIn('coin_id', $packs->pluck('id')->all())->distinct()->pluck('coin_id')->all()
                    : [];
                $free = array_values(array_diff($packs->pluck('id')->all(), $used));
                if ($free !== []) {
                    DB::table('coins')->whereIn('id', $free)->delete();
                }
            }

            $stillUsed = Schema::hasTable('coins') ? DB::table('coins')->whereIn('payment_gateway_id', $ids)->distinct()->pluck('payment_gateway_id')->all() : [];
            $removable = array_values(array_diff($ids, $stillUsed));
            if ($removable !== []) {
                DB::table('payment_coins')->whereIn('id', $removable)->delete();
            }
            if ($stillUsed !== []) {
                DB::table('payment_coins')->whereIn('id', $stillUsed)->update(['status' => 0]);
            }
        });
    }

    public function down(): void
    {
        if (! is_file($this->backupPath()) || ! Schema::hasTable('payment_coins')) {
            return;
        }

        $saved = json_decode((string) file_get_contents($this->backupPath()), true);
        if (! is_array($saved)) {
            return;
        }

        DB::transaction(function () use ($saved) {
            foreach (['payment_coins', 'coins', 'settings'] as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach ($saved[$table] ?? [] as $row) {
                    DB::table($table)->insertOrIgnore($row);
                }
            }
        });
    }
};
