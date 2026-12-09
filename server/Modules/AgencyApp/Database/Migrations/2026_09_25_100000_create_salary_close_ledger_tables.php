<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The salary engine's close bookkeeping, in the database (voice-room/
 * meow-live-backend#210, third review).
 *
 * It lived in Cache::forever, and the cache is not durable here: ordinary
 * panel actions flush it whole (cache:clear from the gift screens,
 * Cache::flush from the grid sorter). A flush between a month close that
 * timed out and the next sweep re-anchored the "tracked since" month past
 * the unclosed one - September never closed - and read the retry and
 * give-up lists as empty. Money state does not belong there.
 *
 * salary_month_closes - one row per month. status 'closed' is the mark a
 *   sweep checks before touching a new month (settlePendingMonthClose).
 *   The row this migration writes, status 'tracking_start', is the month the
 *   code was deployed in: the earliest row in the table is where tracking
 *   starts, so no month closed before this existed is ever replayed. Same
 *   (year, month) key moves from 'tracking_start' to 'closed' by update.
 *
 * salary_unsettled_hosts - one row per host per closed window a closing pass
 *   could not calculate: open (settled_at and gave_up_at NULL) until a retry
 *   or salary:settle-host settles it, or MAX_UNSETTLED_ATTEMPTS gives up on
 *   it. `anchor` and (month, year) are exactly what the closing pass ran with,
 *   so a retry replays it; window_start/window_end/period_type identify the
 *   window for people and for the unique key.
 *
 * New tables only; nothing existing is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('salary_month_closes')) {
            Schema::create('salary_month_closes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->string('status', 20);
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->unique(['year', 'month'], 'uq_salary_month_closes_month');
            });

            $now = now();

            DB::table('salary_month_closes')->insert([
                'year'       => (int) $now->year,
                'month'      => (int) $now->month,
                'status'     => 'tracking_start',
                'closed_at'  => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('salary_unsettled_hosts')) {
            Schema::create('salary_unsettled_hosts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('period_type', 20);
                $table->date('window_start');
                $table->date('window_end');
                $table->unsignedTinyInteger('month');
                $table->unsignedSmallInteger('year');
                $table->dateTime('anchor')->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->text('last_error')->nullable();
                $table->timestamp('gave_up_at')->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'window_start', 'period_type'], 'uq_salary_unsettled_hosts_window');
                // The sweep's only read: the open rows.
                $table->index(['settled_at', 'gave_up_at'], 'idx_salary_unsettled_hosts_state');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_unsettled_hosts');
        Schema::dropIfExists('salary_month_closes');
    }
};
