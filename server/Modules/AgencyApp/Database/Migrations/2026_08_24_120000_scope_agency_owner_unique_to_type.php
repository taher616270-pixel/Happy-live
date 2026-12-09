<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Re-scope the agency owner constraint to (app_owner_id, type).
 *
 * 2026_08_11_110000 added UNIQUE(app_owner_id) to stop two concurrent
 * ownership transfers from both writing the same owner. The race it closes is
 * real, but the scope was wrong: `agencies` holds two distinct entities that
 * merely share a table — host agencies (type = 1) and shipping agencies
 * (type = 2), each with its own model, scope and approval flow.
 *
 * So a user who owned a shipping agency could not be approved for a host
 * agency: the insert hit the index and the admin got a raw 500 (a client,
 * 2026-08-24). Owning one of each is explicitly allowed by the owner, so the
 * constraint — not the flows — is what has to change.
 *
 * The composite index keeps the original protection intact: two transfers
 * racing for the same owner within the same type still collide with 1062.
 * MySQL allows multiple NULLs in a UNIQUE index, so ownerless agencies stay
 * unaffected, exactly as before.
 */
return new class extends Migration
{
    private const OLD_INDEX = 'uq_agencies_app_owner_id';
    private const NEW_INDEX = 'uq_agencies_app_owner_id_type';

    public function up(): void
    {
        if (! Schema::hasColumn('agencies', 'app_owner_id') || ! Schema::hasColumn('agencies', 'type')) {
            return;
        }

        if ($this->hasIndex(self::NEW_INDEX)) {
            return;
        }

        // Fail before touching anything, naming the rows to fix — the same
        // courtesy the migration this replaces extended to the operator.
        $duplicates = DB::table('agencies')
            ->selectRaw('app_owner_id, type, COUNT(*) AS c')
            ->whereNotNull('app_owner_id')
            ->groupBy('app_owner_id', 'type')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $detail = $duplicates
                ->map(fn ($row) => "app_owner_id={$row->app_owner_id} type={$row->type} rows={$row->c}")
                ->implode('; ');

            throw new RuntimeException(
                'Cannot add UNIQUE index on agencies(app_owner_id, type): duplicates already exist — '
                . $detail . '. Deduplicate them and re-run this migration.'
            );
        }

        Schema::table('agencies', function (Blueprint $table) {
            $table->unique(['app_owner_id', 'type'], self::NEW_INDEX);
        });

        if ($this->hasIndex(self::OLD_INDEX)) {
            Schema::table('agencies', function (Blueprint $table) {
                $table->dropUnique(self::OLD_INDEX);
            });
        }
    }

    public function down(): void
    {
        // Restoring the narrower index can fail on data that is legitimate
        // under the composite one, so it is attempted only when it can succeed.
        if (! $this->hasIndex(self::OLD_INDEX)) {
            $conflicts = DB::table('agencies')
                ->selectRaw('app_owner_id, COUNT(*) AS c')
                ->whereNotNull('app_owner_id')
                ->groupBy('app_owner_id')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if (! $conflicts) {
                Schema::table('agencies', function (Blueprint $table) {
                    $table->unique('app_owner_id', self::OLD_INDEX);
                });
            }
        }

        if ($this->hasIndex(self::NEW_INDEX)) {
            Schema::table('agencies', function (Blueprint $table) {
                $table->dropUnique(self::NEW_INDEX);
            });
        }
    }

    private function hasIndex(string $indexName): bool
    {
        return count(DB::select('SHOW INDEX FROM `agencies` WHERE Key_name = ?', [$indexName])) > 0;
    }
};
