<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#212: UserCoinLogHelper::logByType()'s
 * fallback (adversarial review 2026-09-24, MEDIUM-3: run the queue job's
 * own handle() synchronously when dispatch() throws, so a Redis blip never
 * silently drops a financial-audit row) has a narrower race the fallback
 * itself does not close: dispatch() can succeed - the job genuinely reaches
 * the queue and a worker will run it - while something AFTER the push
 * (reading the ack over the same Redis connection) still throws. The catch
 * block cannot tell that apart from "never reached the queue" and runs
 * handle() synchronously anyway ⇒ the row gets written twice, once by the
 * worker and once by the synchronous fallback.
 *
 * Only the two jobs that reach UserCoinLogHelper's queue_job branch
 * (LogUserCumulativeCoinProfit, LogUserCoinProfit) need this - every other
 * UserCoinLogType has queue_job => null and never dispatches at all.
 *
 * Same shape as idempotency_keys / game_processed_orders: a single UNIQUE
 * index is the source of truth, not a check-then-write. Whichever of the
 * two possible runs (worker or synchronous fallback) claims the key first
 * proceeds; the loser's insert collides and it skips - an idempotent no-op,
 * not an error. A dedicated table rather than a column on user_coin_logs on
 * purpose: LogUserCumulativeCoinProfit does not always INSERT a new
 * user_coin_logs row - it can UPDATE (merge into) an EXISTING one - so the
 * claim has nothing to naturally live on inside that table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coin_log_dispatch_claims')) {
            return;
        }

        Schema::create('coin_log_dispatch_claims', function (Blueprint $table) {
            $table->id();
            $table->string('dispatch_key', 64);
            $table->timestamps();

            $table->unique('dispatch_key', 'coin_log_dispatch_claims_dispatch_key_unique');
            $table->index('created_at', 'coin_log_dispatch_claims_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_log_dispatch_claims');
    }
};
