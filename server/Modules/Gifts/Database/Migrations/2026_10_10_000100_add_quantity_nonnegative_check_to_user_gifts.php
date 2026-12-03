<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#936: the bag could go negative. The charge now refuses a send the bag cannot
 * cover (UpdateUserWhenSendGift::sendFromBagAndRemoveGift); this is the second belt, in the table itself,
 * so no future writer can take the bag below zero either.
 *
 * Guarded: a database that already holds a negative row is left alone with a warning (that row is a client
 * data fix - a one-off script under permission - not a migration's business), and a database that already
 * carries the constraint is not touched. Reversible.
 */
return new class extends Migration
{
    private const CONSTRAINT = 'user_gifts_quantity_nonnegative';

    public function up(): void
    {
        if (! Schema::hasTable('user_gifts') || $this->constraintExists()) {
            return;
        }

        $negative = (int) DB::table('user_gifts')->where('quantity', '<', 0)->count();
        if ($negative > 0) {
            Log::warning('user_gifts CHECK (quantity >= 0) NOT added: negative rows exist and need a one-off fix first', [
                'negative_rows' => $negative,
            ]);

            return;
        }

        DB::statement('ALTER TABLE `user_gifts` ADD CONSTRAINT `' . self::CONSTRAINT . '` CHECK (`quantity` >= 0)');
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_gifts') || ! $this->constraintExists()) {
            return;
        }

        DB::statement('ALTER TABLE `user_gifts` DROP CONSTRAINT `' . self::CONSTRAINT . '`');
    }

    private function constraintExists(): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'user_gifts')
            ->where('CONSTRAINT_NAME', self::CONSTRAINT)
            ->exists();
    }
};
