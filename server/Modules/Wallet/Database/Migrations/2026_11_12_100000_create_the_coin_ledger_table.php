<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * f_wallet__coin_ledger: the append-only double-entry record of every coin movement (L1, shadow: it is written next to
 * user_coin_logs and nothing reads it for a balance). One operation = two or more legs (txn_id, leg_no) that sum to zero
 * inside their unit. Amounts are bigint in the smallest unit (1 coin; 0.0001 USD), never float.
 *
 * Immutable in the DATABASE (BEFORE UPDATE / BEFORE DELETE triggers raise SQLSTATE 45000), not by convention; created_at has
 * no ON UPDATE. No foreign key and no cascade: a financial record outlives the rows it names. TRUNCATE is raw DDL no
 * application path reaches (stated, not solved, as for the target tables).
 *
 * Add-only: a server that already has the table keeps it untouched.
 */
return new class extends Migration
{
    private const TABLE = 'f_wallet__coin_ledger';

    private const TRIGGERS = [
        'f_wallet__coin_ledger_never_updated' => ['BEFORE UPDATE', 'A coin ledger line is history: a correction is a new line that reverses it.'],
        'f_wallet__coin_ledger_never_deleted' => ['BEFORE DELETE', 'A coin ledger line is history and is never deleted.'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS `f_wallet__coin_ledger` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `txn_id` char(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `leg_no` tinyint unsigned NOT NULL,
  `unit` varchar(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'coin',
  `account_kind` varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_ref` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `user_id` bigint unsigned NULL DEFAULT NULL,
  `amount` bigint NOT NULL,
  `balance_after` bigint NULL DEFAULT NULL,
  `class` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `feature` varchar(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `legacy_type` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `counterparty_kind` varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `counterparty_ref` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `ref_type` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `ref_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `claim_ref` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `group_id` char(26) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `rate_n` decimal(20,6) NULL DEFAULT NULL,
  `usd_value` bigint NULL DEFAULT NULL,
  `fee_percent` decimal(5,2) NULL DEFAULT NULL,
  `idempotency_key` varchar(191) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `reverses_id` bigint unsigned NULL DEFAULT NULL,
  `actor_admin_id` bigint unsigned NULL DEFAULT NULL,
  `meta` json NULL DEFAULT NULL,
  `legacy_source` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `legacy_id` bigint NULL DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `f_wallet__coin_ledger_txn_leg_unique` (`txn_id`, `leg_no`),
  UNIQUE KEY `f_wallet__coin_ledger_user_key_unique` (`user_id`, `idempotency_key`),
  UNIQUE KEY `f_wallet__coin_ledger_legacy_unique` (`legacy_source`, `legacy_id`),
  UNIQUE KEY `f_wallet__coin_ledger_entity_key_unique` (`account_ref`, `idempotency_key`),
  KEY `f_wallet__coin_ledger_user_id_index` (`user_id`, `id`),
  KEY `f_wallet__coin_ledger_class_created_index` (`class`, `created_at`),
  KEY `f_wallet__coin_ledger_claim_ref_index` (`claim_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        }

        $this->ensureEntityKeyIndex();

        // a trigger is created only when it is missing (nothing is dropped, a migration of a financial table never removes)
        $have = array_map('strtolower', DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::raw('DATABASE()'))->where('EVENT_OBJECT_TABLE', self::TABLE)->pluck('TRIGGER_NAME')->all());
        foreach (self::TRIGGERS as $name => [$timing, $message]) {
            if (in_array(strtolower($name), $have, true)) {
                continue;
            }
            DB::unprepared(
                'CREATE TRIGGER `' . $name . '` ' . $timing . ' ON `' . self::TABLE . '` FOR EACH ROW '
                . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = " . DB::getPdo()->quote($message)
            );
        }

        $present = array_map(
            fn ($row) => strtolower((string) ((array) $row)['Trigger']),
            DB::select('SHOW TRIGGERS LIKE ' . DB::getPdo()->quote(self::TABLE))
        );
        if (count(array_intersect($present, array_keys(self::TRIGGERS))) !== count(self::TRIGGERS)) {
            throw new RuntimeException('the coin ledger triggers were not created: refusing to record this migration as done');
        }
    }

    /** the key of an ENTITY movement (account_ref + idempotency_key) is unique: a repeated one is a replay, not a second movement */
    private function ensureEntityKeyIndex(): void
    {
        $has = DB::table('information_schema.STATISTICS')->where('TABLE_SCHEMA', DB::raw('DATABASE()'))->where('TABLE_NAME', self::TABLE)
            ->where('INDEX_NAME', 'f_wallet__coin_ledger_entity_key_unique')->exists();
        if (! $has) {
            DB::statement('ALTER TABLE `' . self::TABLE . '` ADD UNIQUE KEY `f_wallet__coin_ledger_entity_key_unique` (`account_ref`, `idempotency_key`)');
        }
    }

    public function down(): void
    {
        // nothing: a financial table is never dropped by a rollback
    }
};
