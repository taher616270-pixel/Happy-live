<?php

use Illuminate\Database\Migrations\Migration;

/*
 * Kept only so the name stays in the migrations table of every server that already ran it. It once replayed a base migration that
 * writes another feature's tables and only READS gift_logs; a replay writes this feature's own tables only, so it never changed
 * a row, and that base migration is not part of the base or of this feature (it ships with the feature whose tables it fills).
 * Requiring it broke the first install of the gifts on a server without that feature. Nothing to do here.
 */
return new class extends Migration
{
    public function up(): void
    {
        // nothing: see above
    }

    public function down(): void
    {
        // nothing
    }
};
