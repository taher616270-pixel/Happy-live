<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision (2026-09-01, verbatim): "there is no such thing as a deleted
 * agency — bring them back." An agency is a permanent entity; only its owner
 * seat can be vacated.
 *
 * Root cause this repairs: agencies.deleted_at (Agency uses SoftDeletes) is
 * invisible to uq_agencies_app_owner_id_type — a UNIQUE index has no concept
 * of soft-delete. A soft-deleted agency row still holds its old
 * app_owner_id, so that user is permanently blocked from ever owning another
 * agency of the same type (every attempt hits the UNIQUE index and either a
 * raw 1062 or the misleading "already an owner of another agency" message —
 * misleading because the agency they supposedly still own is invisible,
 * soft-deleted, and un-editable). The admin UI has no restore action, so
 * there was no way out. Verified live on a client server: 4 soft-deleted
 * agencies, 3 users locked out this way (one on both host and shipping
 * types), and one soft-deleted agency's own wallet holding $3 that
 * PaySalariesAction could never reach (Agency::findOrFail 404s on a
 * soft-deleted row).
 *
 * Fix, in order:
 *  1. deleted_at = NULL for every soft-deleted agency (host + shipping share
 *     this table) — they become visible and editable again.
 *  2. app_owner_id = NULL for every one of those rows. This is NOT "the
 *     owner is 0" (0 is a real, colliding value under the UNIQUE index —
 *     verified empirically: two agencies of the same type with
 *     app_owner_id = 0 hit 1062, while NULL is the only value MySQL's
 *     UNIQUE index allows to repeat). NULL is what actually frees the old
 *     owner from the index and matches the owner's own description: "the
 *     owner's spot is empty until someone new is assigned." The admin panel
 *     now supports assigning a new owner to an ownerless agency in-place
 *     (AgencyController@update, the existing hardened transfer path).
 *
 * Deliberately NOT done: restoring members' users.agency_id. It was zeroed
 * out at delete time (UserHandling::kickOfAllUsersFromAgency) and those users
 * have since moved on — forcing them back into a resurrected agency would
 * silently steal them from wherever they are now.
 *
 * down(): does not re-delete these agencies. Re-applying deleted_at is
 * exactly the bug this migration exists to undo, and there is no owner to
 * reinvent for the app_owner_id that was cleared. Rolling back only reverses
 * the parts that have a safe, symmetric inverse (none here) — see the code
 * comment in down() for why it is intentionally a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agencies')
            || ! Schema::hasColumn('agencies', 'deleted_at')
            || ! Schema::hasColumn('agencies', 'app_owner_id')
        ) {
            Log::warning('restore_soft_deleted_agencies_and_vacate_owner: agencies table/columns missing, skipping.');

            return;
        }

        $affected = DB::table('agencies')
            ->whereNotNull('deleted_at')
            ->get(['id', 'name', 'type', 'app_owner_id']);

        if ($affected->isEmpty()) {
            Log::info('restore_soft_deleted_agencies_and_vacate_owner: no soft-deleted agencies found, nothing to restore.');

            return;
        }

        DB::table('agencies')
            ->whereNotNull('deleted_at')
            ->update([
                'deleted_at' => null,
                'app_owner_id' => null,
            ]);

        Log::info(sprintf(
            'restore_soft_deleted_agencies_and_vacate_owner: restored %d agency row(s), now ownerless.',
            $affected->count()
        ), [
            'agency_ids' => $affected->pluck('id')->all(),
            'previous_owner_ids' => $affected->pluck('app_owner_id')->filter()->unique()->values()->all(),
        ]);
    }

    public function down(): void
    {
        // Intentionally a no-op. Re-setting deleted_at would recreate the
        // exact bug this migration fixes (an owner permanently locked out of
        // owning any agency of that type), and there is no source of truth
        // for what app_owner_id used to be — inventing one would assign a
        // real user as owner of an agency without their or an admin's
        // action. Rolling back this migration leaves the agencies restored.
        Log::info('restore_soft_deleted_agencies_and_vacate_owner: down() is a no-op by design, see migration docblock.');
    }
};
