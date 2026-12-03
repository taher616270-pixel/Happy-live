<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * paid_until: the moment what a country paid for ends, written when the request is approved (the end of the placement it put on show;
 * a later approval for the same placement writes a later one). A placement is protected from the admin's edits only until then: a request
 * approved months ago must not lock a placement the admin has put there since.
 *
 * Rows that were approved before the column existed get the shortest it can be - the decision plus the hours that were paid
 * (the decision date, or the last update when there is none) - which is what the protection used to be computed from.
 * Idempotent: it fills only the approved rows that have none.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('superadmin_banner_requests', 'paid_until')) {
            Schema::table('superadmin_banner_requests', function (Blueprint $table) {
                $table->dateTime('paid_until')->nullable();
            });
        }

        DB::table('superadmin_banner_requests')->where('status', 'approved')->whereNull('paid_until')->orderBy('id')
            ->select(['id', 'hours', 'decided_at', 'updated_at', 'created_at'])
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $from = $row->decided_at ?: ($row->updated_at ?: $row->created_at);
                    if (! $from) {
                        continue;
                    }
                    DB::table('superadmin_banner_requests')->where('id', $row->id)->whereNull('paid_until')
                        ->update(['paid_until' => Carbon::parse($from)->addHours((int) ($row->hours ?? 1))->format('Y-m-d H:i:s')]);
                }
            });
    }

    public function down(): void
    {
        // the column is the record of how long a country's payment protects its placement: never dropped by a rollback
    }
};
