<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many chats a member of this VIP level may pin to the top of the chat list, beyond what the chat's own setting allows.
 * 0 = no extra pin. The chat takes the largest of its setting and every limit offered through the chat.pin_limit panel slot.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('o_vips') && ! Schema::hasColumn('o_vips', 'chat_pin_limit')) {
            DB::statement('ALTER TABLE `o_vips` ADD COLUMN `chat_pin_limit` INT UNSIGNED NOT NULL DEFAULT 0, ALGORITHM=INSTANT');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('o_vips', 'chat_pin_limit')) {
            DB::statement('ALTER TABLE `o_vips` DROP COLUMN `chat_pin_limit`');
        }
    }
};
