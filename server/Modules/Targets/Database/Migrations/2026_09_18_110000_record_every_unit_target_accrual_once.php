<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The receipt that makes an accrual exactly-once.
 *
 * WHY THE SEQUENCE INDEX WAS NOT ENOUGH. UNIQUE (user_id, epoch,
 * unit_sequence) on unit_target_payouts stops two writers PAYING THE SAME
 * ORDINAL. It cannot stop the same gift being COUNTED twice, because the
 * replay is handed the next ordinal and its payout is perfectly legal. And a
 * replay is ordinary, not exotic: the accrual runs on the `increment-diamond`
 * queue, which is the database driver with retry_after 300 and a worker started
 * without --timeout, so a worker killed after its transaction committed has its
 * job redelivered. Measured: one 1000-diamond gift, the job
 * handled twice, counted 2000 and the host paid 20.00.
 *
 * WHAT THE KEY IS. A uuid minted ONCE, at dispatch, and carried in the job
 * payload - so every delivery of that job carries the same key and the second
 * one finds its own receipt. This is the same device UserEarningsObserver
 * already uses for the wallet credit (operationId), for the same reason.
 *
 * The row is written under the host's counter lock, inside the accrual's own
 * transaction, so the check and the write cannot be interleaved by a second
 * delivery of the same job. The UNIQUE index is the backstop, not the
 * mechanism.
 *
 * REVERSALS SHARE THE TABLE. A reversal delivered twice would give the host's
 * dollars back twice; `diamonds` is signed and a reversal is a negative row.
 *
 * THE COLUMN WAS VARCHAR(64) WHEN THIS FIRST SHIPPED and is created as
 * BINARY(16) here so a fresh install never needs the conversion that
 * 2026_09_18_130000 performs; that migration converts the databases which took
 * the earlier shape and returns immediately on every other.
 *
 * IT GROWS WITH GIFTS RECEIVED. One row per gift per host, which is the same
 * order as gift_logs. There is no retention policy here on purpose: a key can
 * only be pruned once no delivery of its job can still arrive, and the queue -
 * not this table - is what knows that. A pruning command belongs with whoever
 * owns the queue's retention.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('unit_target_accruals')) {
            return;
        }

        Schema::create('unit_target_accruals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('epoch')->default(0);
            // Signed: a reversal is a negative accrual, recorded here so a
            // redelivered reversal cannot give the dollars back twice.
            $table->bigInteger('diamonds');
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            // The identity of the delivery, minted once at dispatch and kept
            // as the first 16 bytes of its SHA-256 - see
            // UnitTargetAccrual::digestFor(). SIXTEEN BYTES, not the key: this
            // is the only table of the unit engine that grows with gifts received, and a
            // VARCHAR(64) in utf8mb4 is up to 256 bytes in the row and again in
            // the unique index.
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'epoch', 'id'], 'idx_unit_target_accruals_user_epoch');
            // The pruner's read: everything older than a date.
            $table->index('created_at', 'idx_unit_target_accruals_created');
        });

        // RAW, not $table->binary(): the fluent helper's length and fixed-width
        // arguments are not honoured by every grammar this codebase runs on -
        // measured, MariaDB 10.4 took it as a BLOB and indexed it USING HASH,
        // which is neither the 16 bytes this exists for nor the index the
        // exactly-once guarantee is argued from.
        DB::statement('ALTER TABLE `unit_target_accruals` ADD COLUMN `accrual_digest` BINARY(16) NOT NULL');
        DB::statement(
            'ALTER TABLE `unit_target_accruals` ADD UNIQUE INDEX `uq_unit_target_accruals_digest` (`accrual_digest`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_target_accruals');
    }
};
