<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#107 (the core wallet half; the open salary row guard is in the agencies' own migration).
 *
 * CORE WALLET NAMES. Every writer finds a wallet by name, and CoreWallet::credit()
 * runs outside a transaction on the invitation path, where its lockForUpdate
 * holds nothing. Measured 2026-09-16: no duplicate name on the five servers.
 *
 * It was the base migration 2026_09_17_230000_unique_open_salary_row_and_core_wallet_name (one file for both features); every step
 * checks what is already there, so a server that ran it is left as it is. Existing duplicates are money rows: if any exist the
 * migration refuses, names them, and changes nothing (the #99 correction first, then migrate).
 */
return new class extends Migration
{
    private const WALLET_INDEX = 'uq_core_wallets_name';
    private const LOCK_WAIT_SECONDS = 10;
    private const ONLINE = ', ALGORITHM=INPLACE, LOCK=NONE';

    public function up(): void
    {
        $this->refuseIfDuplicatesExist();

        $this->withBoundedLockWait(function (): void {
            if (Schema::hasTable('core_wallets') && !$this->indexExists('core_wallets', self::WALLET_INDEX)) {
                DB::statement('ALTER TABLE `core_wallets` ADD UNIQUE INDEX `' . self::WALLET_INDEX . '` (`name`)' . self::ONLINE);
            }
        });
    }

    public function down(): void
    {
        $this->withBoundedLockWait(function (): void {
            if (Schema::hasTable('core_wallets') && $this->indexExists('core_wallets', self::WALLET_INDEX)) {
                DB::statement('ALTER TABLE `core_wallets` DROP INDEX `' . self::WALLET_INDEX . '`' . self::ONLINE);
            }
        });
    }

    private function refuseIfDuplicatesExist(): void
    {
        if (!Schema::hasTable('core_wallets') || $this->indexExists('core_wallets', self::WALLET_INDEX)) {
            return;
        }

        $names = DB::table('core_wallets')->select('name')->groupBy('name')->havingRaw('COUNT(*) > 1')->pluck('name')->all();

        if ($names) {
            throw new \RuntimeException(
                'Refusing to add the #107 unique guard: duplicates exist, and resolving them moves money.'
                . ' Nothing was changed. Resolve them first (the #99 correction), then migrate again. '
                . 'core_wallets names used more than once: ' . implode(', ', $names)
            );
        }
    }

    private function withBoundedLockWait(callable $alter): void
    {
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS v')->v;
        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            $alter();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . $previous);
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
