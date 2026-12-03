<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The notifications inbox: what a user did with a message (read it, opened it from the push) is one row of official_message_reads.
     */
    public function up(): void
    {
        if (! Schema::hasTable('official_message_reads')) {
            Schema::create('official_message_reads', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('official_message_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('read_at')->nullable();
                $table->timestamp('opened_at')->nullable();
                $table->unique(['user_id', 'official_message_id'], 'omr_user_message_unique');
                $table->index(['official_message_id', 'opened_at'], 'omr_message_opened_index');
                $table->index(['official_message_id', 'read_at'], 'omr_message_read_index');
            });
        }
    }

    public function down(): void
    {
    }

};
