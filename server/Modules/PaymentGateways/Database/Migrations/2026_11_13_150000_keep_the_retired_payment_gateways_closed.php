<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-11-13: nothing that a running server holds is deleted; a gateway that has no add-on any more is CLOSED (status 0), never removed.
 *
 * Two things deleted rows on a server that was already running:
 *  - 2026_11_03_100000_remove_the_retired_payment_gateways removed the rows of the retired gateways (it wrote a JSON backup of them first);
 *  - PaymentGatewaysSeeder deleted every payment_coins row whose type is outside the add-ons' list, with no backup (on Meow: fawry, id 1, which two packs
 *    and 38 coin_logs rows still point at).
 *
 * That migration already ran on servers, so it is not edited: this one comes after it and gives the rows back, closed.
 *  1. The rows in the backup file (payment_coins, their packs, their settings) that are not in the tables are inserted again, the gateways with status 0. A row
 *     that exists is never touched.
 *  2. A pack whose payment_gateway_id has no payment_coins row (the seeder's deletion has no backup) gets its gateway row back with the SAME id, status 0, of
 *     the type its coin_logs name (coin_logs.method); with no logs, or a type that is taken, `retired_<id>`. The packs are no longer orphans.
 * Running it again changes nothing. down() removes nothing: what a server holds is kept.
 */
return new class extends Migration
{
    /** coin_logs.method values that name a gateway by another word than its payment_coins.type */
    private const METHOD_TYPE = ['card' => 'strip'];

    private function backupPath(): string
    {
        return storage_path('app/backups/retired_payment_gateways.json');
    }

    public function up(): void
    {
        if (! Schema::hasTable('payment_coins')) {
            return;
        }

        DB::transaction(function () {
            $this->restoreFromTheBackup();
            $this->giveOrphanedPacksTheirGatewayBack();
        });
    }

    private function restoreFromTheBackup(): void
    {
        if (! is_file($this->backupPath())) {
            return;
        }
        $saved = json_decode((string) file_get_contents($this->backupPath()), true);
        if (! is_array($saved)) {
            return;
        }

        foreach ($saved['payment_coins'] ?? [] as $row) {
            if (! isset($row['id']) || DB::table('payment_coins')->where('id', $row['id'])->exists()) {
                continue;
            }
            $row['status'] = 0;
            DB::table('payment_coins')->insertOrIgnore($row);
        }

        foreach (['coins', 'settings'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($saved[$table] ?? [] as $row) {
                if (isset($row['id']) && ! DB::table($table)->where('id', $row['id'])->exists()) {
                    DB::table($table)->insertOrIgnore($row);
                }
            }
        }
    }

    private function giveOrphanedPacksTheirGatewayBack(): void
    {
        if (! Schema::hasTable('coins') || ! Schema::hasColumn('coins', 'payment_gateway_id')) {
            return;
        }

        $orphans = DB::table('coins')->whereNotNull('payment_gateway_id')->where('payment_gateway_id', '>', 0)
            ->whereNotIn('payment_gateway_id', DB::table('payment_coins')->select('id'))
            ->distinct()->pluck('payment_gateway_id');

        foreach ($orphans as $id) {
            $type = null;
            if (Schema::hasTable('coin_logs') && Schema::hasColumn('coin_logs', 'coin_id') && Schema::hasColumn('coin_logs', 'method')) {
                // the method a purchase writes is not always the gateway's type: Stripe writes 'card' (StripeController), its row's type is 'strip'
                $counts = [];
                $methods = DB::table('coin_logs')->whereIn('coin_id', DB::table('coins')->where('payment_gateway_id', $id)->select('id'))
                    ->whereNotNull('method')->where('method', '<>', '')->groupBy('method')->selectRaw('method, COUNT(*) as n')->pluck('n', 'method');
                foreach ($methods as $method => $n) {
                    $key = self::METHOD_TYPE[$method] ?? $method;
                    $counts[$key] = ($counts[$key] ?? 0) + (int) $n;
                }
                arsort($counts);
                $type = array_key_first($counts);
            }
            $row = ['id' => $id, 'title' => (string) ($type ?? 'retired_' . $id), 'photo' => null, 'status' => 0, 'created_at' => now(), 'updated_at' => now()];
            foreach (['type' => $type, 'package_type' => 'user', 'description' => 'kept closed: the gateway row was removed while packs still pointed at it'] as $col => $val) {
                if (Schema::hasColumn('payment_coins', $col)) {
                    $row[$col] = $val;
                }
            }
            if (isset($row['type'], $row['package_type']) && DB::table('payment_coins')->where('type', $row['type'])->where('package_type', $row['package_type'])->exists()) {
                $row['type'] = 'retired_' . $id;
            }
            if (! isset($row['type']) && Schema::hasColumn('payment_coins', 'type')) {
                $row['type'] = 'retired_' . $id;
            }
            DB::table('payment_coins')->insert($row);
        }
    }

    public function down(): void
    {
        // nothing is removed: a gateway row that a server holds is closed, never deleted
    }
};
