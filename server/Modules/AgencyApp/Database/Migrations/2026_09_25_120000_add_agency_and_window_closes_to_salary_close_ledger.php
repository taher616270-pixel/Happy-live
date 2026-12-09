<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fourth review of voice-room/meow-live-backend#210.
 *
 * salary_unsettled_hosts.agency_id - the agency the host was in when the
 *   closing pass lost him. A closed tiered window belongs to the agency it was
 *   earned in; the engine prices a host against the agency he is in NOW, so a
 *   retry after a transfer wrote a $0 row under the new agency, nothing under
 *   the old one, and marked the record settled. With the agency recorded, a
 *   retry or salary:settle-host refuses a host who has moved instead. NULL on
 *   rows written before this column: unknown, see SalaryCloseLedger.
 *
 * salary_window_closes - the agencies:close-target-window claim, in the database. It
 *   was a Cache::add taken BEFORE the pass: a process killed mid-pass left
 *   hosts never calculated and never recorded, and a cache flush let a closed
 *   window be closed again. One row per (period_type, window_start): 'running'
 *   while a pass is on it, 'closed' once one ran through. A row left
 *   'running' is resumed by the next run that holds the salary engine lock -
 *   holding it proves nothing else is on the window.
 *
 * A column added to a table 2026_09_25_100000 created, and a new table; both
 * checked before they are touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('salary_unsettled_hosts') && ! Schema::hasColumn('salary_unsettled_hosts', 'agency_id')) {
            Schema::table('salary_unsettled_hosts', function (Blueprint $table) {
                $table->unsignedBigInteger('agency_id')->nullable()->after('user_id');
            });
        }

        if (! Schema::hasTable('salary_window_closes')) {
            Schema::create('salary_window_closes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('period_type', 20);
                $table->date('window_start');
                $table->date('window_end');
                $table->string('status', 20);
                $table->unsignedInteger('runs')->default(0);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->unique(['period_type', 'window_start'], 'uq_salary_window_closes_window');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_window_closes');

        if (Schema::hasTable('salary_unsettled_hosts') && Schema::hasColumn('salary_unsettled_hosts', 'agency_id')) {
            Schema::table('salary_unsettled_hosts', function (Blueprint $table) {
                $table->dropColumn('agency_id');
            });
        }
    }
};
