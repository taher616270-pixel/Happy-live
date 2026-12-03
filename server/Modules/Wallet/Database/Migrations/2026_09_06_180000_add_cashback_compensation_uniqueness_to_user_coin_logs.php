<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One cashback-loss refund per user, enforced by the database.
 *
 * Four code paths pay this refund - CompensateCashbackLossJob, and
 * CashbackCompensationController's compensateUser/compensateSelected/
 * compensateAll - and every one of them decided "has this user been paid
 * already?" by SELECTing user_coin_logs before writing to it. That is a
 * check-then-act across two statements, so two callers that both read before
 * either wrote both saw "not paid" and both paid. CashbackReportControllerSimple
 * made it worse by snapshotting the eligible list in the request and handing it
 * to the job, which re-runs no check at all when it is given a list: a double
 * click dispatched two jobs carrying the same names.
 *
 * Locking the users row (all four already do) does not help. It serialises the
 * two transactions, but neither of them refuses to write, so serialisation just
 * turns a simultaneous double payment into a sequential one.
 *
 * So the guard is moved into the write itself, the same way room target
 * distribution was fixed: there, the payout is bounded by what the ledger
 * already holds for the cycle, so a second call cannot pay twice no matter how
 * it is timed. Here the ledger row IS the payment record, so the constraint
 * goes on the row. A virtual column projects user_id for refund rows only and
 * NULL for everything else, and a UNIQUE index over it lets MySQL reject the
 * second refund row for a user outright. MySQL permits unlimited NULLs in a
 * unique index, so the other ~99% of user_coin_logs is unaffected.
 *
 * This holds regardless of ordering, worker count, queue retries, a stale
 * preloaded list, a fifth code path added later, or a hand-written INSERT from
 * tinker. It is not a check that can be raced - there is no window between the
 * test and the write, because they are the same operation.
 */
return new class extends Migration
{
    private const COLUMN = 'cashback_loss_refund_user_id';
    private const INDEX = 'user_coin_logs_cashback_loss_refund_unique';

    public function up(): void
    {
        if (! Schema::hasTable('user_coin_logs')) {
            return;
        }

        if (Schema::hasColumn('user_coin_logs', self::COLUMN)) {
            return;
        }

        // A database that already contains a double payment cannot take the
        // index, and MySQL would report that as an opaque duplicate-key error
        // naming one row. Ask first, and say exactly what is in the way -
        // deciding what happens to money that has already been handed out is
        // the owner's call, not a migration's.
        $duplicates = DB::select("
            SELECT user_id, COUNT(*) AS rows_n, SUM(amount) AS total_amount
            FROM user_coin_logs
            WHERE type = 'compensation' AND sub_type = 'cashback_loss_refund'
            GROUP BY user_id
            HAVING COUNT(*) > 1
            ORDER BY SUM(amount) DESC
        ");

        if ($duplicates !== []) {
            $extraRows = array_sum(array_map(static fn ($row) => $row->rows_n - 1, $duplicates));
            $sample = implode(', ', array_map(
                static fn ($row) => "user {$row->user_id} x{$row->rows_n} ({$row->total_amount})",
                array_slice($duplicates, 0, 10)
            ));

            throw new RuntimeException(
                'Refusing to add the cashback compensation uniqueness guard: this database already holds '
                . count($duplicates) . ' user(s) paid the cashback-loss refund more than once ('
                . $extraRows . ' extra row(s)). Those are diamonds already credited, so they are not '
                . "migrated away silently - the owner decides what happens to them first. Affected: {$sample}"
            );
        }

        DB::statement(
            'ALTER TABLE user_coin_logs ADD COLUMN ' . self::COLUMN . ' BIGINT UNSIGNED'
            . " GENERATED ALWAYS AS (CASE WHEN type = 'compensation' AND sub_type = 'cashback_loss_refund'"
            . ' THEN user_id END) VIRTUAL'
        );

        DB::statement(
            'ALTER TABLE user_coin_logs ADD UNIQUE INDEX ' . self::INDEX . ' (' . self::COLUMN . ')'
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_coin_logs') || ! Schema::hasColumn('user_coin_logs', self::COLUMN)) {
            return;
        }

        DB::statement('ALTER TABLE user_coin_logs DROP INDEX ' . self::INDEX);
        DB::statement('ALTER TABLE user_coin_logs DROP COLUMN ' . self::COLUMN);
    }
};
