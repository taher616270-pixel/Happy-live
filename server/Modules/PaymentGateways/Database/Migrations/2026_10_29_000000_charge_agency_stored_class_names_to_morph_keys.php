<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A row that says who owns it by a class name (coin_logs.user_type = 'App\Models\ShippingAgency') broke when the class moved: the old class
 * is gone, so the owner of a pending log could not be loaded and a paid recharge was never credited. The feature now registers fixed morph
 * keys (ChargingAgentsServiceProvider), and this turns every stored old class name of the feature's models into its key, so a later move
 * cannot break the rows again. The columns are the ones that can hold these two models (the owner of a coin log). Safe to run any number
 * of times: it only touches a value that is still an old class name.
 */
return new class extends Migration {
    private const KEYS = [
        'shipping_agency' => [
            'App\Models\ShippingAgency',
            'Modules\PaymentGateways\Entities\ShippingAgency',
        ],
        'shipping_super_admin' => [
            'App\Models\ShippingSuperAdmin',
            'Modules\PaymentGateways\Entities\ShippingSuperAdmin',
        ],
    ];

    private const CHUNK = 5000;

    private const LOCK_WAIT_SECONDS = 5;

    /**
     * There is no index on the type columns, so a plain UPDATE ... WHERE type IN (...) would scan and lock the two biggest money tables
     * while the deploy runs. Each pass first asks, without a lock, which ids hold an old name (nothing to do: skip), then rewrites them by
     * primary-key ranges so only a small range is locked at a time, under a short lock wait.
     */
    public function up(): void
    {
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS v')->v;
        DB::statement('SET SESSION lock_wait_timeout = ?', [self::LOCK_WAIT_SECONDS]);

        try {
            foreach (self::KEYS as $key => $oldNames) {
                foreach (['user_type', 'donor_type'] as $column) {
                    if (Schema::hasTable('coin_logs') && Schema::hasColumn('coin_logs', $column)) {
                        $this->chunked(
                            fn (int $from) => DB::table('coin_logs')->where('id', '>', $from)->whereIn($column, $oldNames)->orderBy('id')->limit(self::CHUNK)->pluck('id'),
                            fn (array $ids) => DB::table('coin_logs')->whereIn('id', $ids)->whereIn($column, $oldNames)->update([$column => $key]),
                        );
                    }
                }
                if (Schema::hasTable('user_coin_logs') && Schema::hasColumn('user_coin_logs', 'user_type')) {
                    $this->chunked(
                        fn (int $from) => DB::table('user_coin_logs')->where('id', '>', $from)->whereIn('user_type', $oldNames)->orderBy('id')->limit(self::CHUNK)->pluck('id'),
                        fn (array $ids) => DB::table('user_coin_logs')->whereIn('id', $ids)->whereIn('user_type', $oldNames)->update(['user_type' => $key]),
                    );
                }
            }
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ?', [$previous]);
        }
    }

    /** @param \Closure(int):\Illuminate\Support\Collection $find ids (after $from) that hold an old name, no lock; @param \Closure(array):void $write */
    private function chunked(\Closure $find, \Closure $write): void
    {
        $from = 0;
        while (true) {
            $ids = $find($from);
            if ($ids->isEmpty()) {
                return;
            }
            $write($ids->all());
            $from = (int) $ids->last();
        }
    }

    public function down(): void
    {
        // the old class names no longer exist; the key is the stored form from now on
    }
};
