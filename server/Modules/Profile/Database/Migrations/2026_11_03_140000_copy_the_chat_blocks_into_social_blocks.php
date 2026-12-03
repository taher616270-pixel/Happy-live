<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app has ONE person-to-person block and the profile owns it (owner decision 11-03). A server whose chat kept blocks of its own
 * (`chat_blocks`) gives the profile those rows here: every block that is ON becomes a row of `social_blocks` (a row that blocks himself is not copied; INSERT IGNORE, so a pair
 * the profile already holds is not touched, and a second run changes nothing; a pair the profile holds with status OFF is turned ON,
 * because the person did block him in the chat and a block is only ever lifted by its owner).
 *
 * `chat_blocks` is only READ, never changed or emptied: it belongs to the chat, which drops it after this has run. When the table is not
 * there (the chat was never installed, or it is installed later and starts empty) there is nothing to copy. down() cannot tell the
 * copied rows from the ones the person made himself, so it leaves them: a block is never lifted by a rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('social_blocks') || ! Schema::hasTable('chat_blocks')) {
            return;
        }

        DB::statement('INSERT IGNORE INTO social_blocks (user_id, from_uid, status, created_at, updated_at)
            SELECT user_id, from_uid, 1, created_at, updated_at FROM chat_blocks WHERE COALESCE(status, 1) = 1 AND user_id <> from_uid');

        DB::statement('UPDATE social_blocks s JOIN chat_blocks c ON c.user_id = s.user_id AND c.from_uid = s.from_uid
            SET s.status = 1 WHERE COALESCE(c.status, 1) = 1 AND c.user_id <> c.from_uid AND s.status <> 1');
    }

    public function down(): void
    {
    }
};
