<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rows 2026_09_06_210000 could not reach.
 *
 * That migration backfilled every user_sallaries row that existed WHEN IT RAN
 * to period_type='monthly', period_start = the 1st of (year, month). What it
 * could not cover is the rows created AFTER it, by the one write path that
 * never learned the period columns: the "host reached no tier" branch of
 * HostEarningsService::calculateRegularTarget(). Its create() listed
 * user_id / month / year / user_agency_id / is_finished and nothing else, so
 * every row it has produced since carries period_type='monthly' from the
 * column default and period_start = NULL.
 *
 * That branch now looks its row up BY THE WINDOW, the way the achieved branch
 * always has — the fix for a quiet daily window overwriting an earned one.
 * NULL does not equal '2026-09-01', so without this restatement the new lookup
 * would walk past every windowless row and open a SECOND row beside it for the
 * same host, month and agency. user_sallaries carries no unique key there (by
 * design — is_finished separates a closed payout from the open one), so nothing
 * would stop it and nothing would report it.
 *
 * Two open rows for one host/month/agency is the only way this fix could move
 * a monthly figure, which is the one thing it is not allowed to do. Hence this.
 *
 * It is a pure restatement, identical in form to the one it completes: the same
 * STR_TO_DATE/LAST_DAY expression over the same (month, year), touching no
 * column but the three window columns, and only on rows that have no window at
 * all. Idempotent, so a re-run after a failed deploy is a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_sallaries') || !Schema::hasColumn('user_sallaries', 'period_start')) {
            return;
        }

        $anchor = "STR_TO_DATE(CONCAT(`year`, '-', LPAD(`month`, 2, '0'), '-01'), '%Y-%m-%d')";

        DB::statement(
            'UPDATE `user_sallaries`'
            . " SET period_type = 'monthly', period_start = {$anchor}, period_end = LAST_DAY({$anchor})"
            . ' WHERE period_start IS NULL'
            . ' AND `month` IS NOT NULL AND `month` > 0'
            . ' AND `year` IS NOT NULL AND `year` > 0'
        );
    }

    /**
     * Not reversed. down() would have to re-NULL the window of rows that are
     * indistinguishable from the ones 2026_09_06_210000 legitimately filled,
     * and blanking a correct window is a worse state than the one this fixes.
     */
    public function down(): void
    {
    }
};
