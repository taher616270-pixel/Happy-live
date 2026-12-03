<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's rule (11-16): a coin figure holds 9e15 (a buyer who sets $1 = 50,000,000 coins reaches 100 billion at once, and a signed int stops at
 * 2,147,483,647). Three columns of this feature are INT and become BIGINT: agent_earning_withdrawal_requests.coins and .usd, users.sub_charger_coins
 * (the charge-level offset: it can be negative, so it stays signed, and stays nullable with no default).
 *
 * Widening loses nothing, and the rows that exist are copied first (the request rows; the users that hold a non-zero offset) into
 * f_payment_gateways__big_numbers_backup_20261116, so an upgrade keeps its data either way (no backup is made twice, or for nothing to save).
 *
 * down() narrows back only when every stored figure still fits an int; otherwise it leaves the wide column alone (it cannot narrow without cutting a value).
 */
return new class extends Migration
{
    private const BACKUP = 'f_payment_gateways__big_numbers_backup_20261116';

    private const INT_MAX = 2147483647;

    private const INT_MIN = -2147483648;

    public function up(): void
    {
        $requests = Schema::hasTable('agent_earning_withdrawal_requests');
        $users = Schema::hasTable('users') && Schema::hasColumn('users', 'sub_charger_coins');
        if (! $requests && ! $users) {
            return;
        }

        $this->backup($requests, $users);

        if ($requests) {
            Schema::table('agent_earning_withdrawal_requests', function (Blueprint $table) {
                if (Schema::hasColumn('agent_earning_withdrawal_requests', 'coins')) {
                    $table->bigInteger('coins')->default(0)->change();
                }
                if (Schema::hasColumn('agent_earning_withdrawal_requests', 'usd')) {
                    $table->bigInteger('usd')->default(0)->change();
                }
            });
        }
        if ($users) {
            Schema::table('users', function (Blueprint $table) {
                $table->bigInteger('sub_charger_coins')->nullable()->default(null)->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('agent_earning_withdrawal_requests')
            && ! DB::table('agent_earning_withdrawal_requests')->where(fn ($q) => $q->where('coins', '>', self::INT_MAX)->orWhere('usd', '>', self::INT_MAX))->exists()) {
            Schema::table('agent_earning_withdrawal_requests', function (Blueprint $table) {
                $table->integer('coins')->default(0)->change();
                $table->integer('usd')->default(0)->change();
            });
        }
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'sub_charger_coins')
            && ! DB::table('users')->where(fn ($q) => $q->where('sub_charger_coins', '>', self::INT_MAX)->orWhere('sub_charger_coins', '<', self::INT_MIN))->exists()) {
            Schema::table('users', function (Blueprint $table) {
                $table->integer('sub_charger_coins')->nullable()->default(null)->change();
            });
        }
    }

    private function backup(bool $requests, bool $users): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            return;
        }
        $hasRequests = $requests && DB::table('agent_earning_withdrawal_requests')->exists();
        $hasUsers = $users && DB::table('users')->whereNotNull('sub_charger_coins')->where('sub_charger_coins', '!=', 0)->exists();
        if (! $hasRequests && ! $hasUsers) {
            return;
        }

        Schema::create(self::BACKUP, function (Blueprint $table) {
            $table->id();
            $table->string('source', 64);
            $table->unsignedBigInteger('row_id');
            $table->bigInteger('coins')->nullable();
            $table->bigInteger('usd')->nullable();
            $table->index(['source', 'row_id'], 'pg_bignum_backup_source_row_idx');
        });
        if ($hasRequests) {
            DB::table(self::BACKUP)->insertUsing(
                ['source', 'row_id', 'coins', 'usd'],
                DB::table('agent_earning_withdrawal_requests')->selectRaw("'agent_earning_withdrawal_requests', id, coins, usd")
            );
        }
        if ($hasUsers) {
            DB::table(self::BACKUP)->insertUsing(
                ['source', 'row_id', 'coins'],
                DB::table('users')->whereNotNull('sub_charger_coins')->where('sub_charger_coins', '!=', 0)->selectRaw("'users.sub_charger_coins', id, sub_charger_coins")
            );
        }
    }
};
