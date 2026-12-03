<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The panel bell on Firebase Web Push: one row per browser an administrator allowed notifications in. token_hash (sha256 of the
     * token) is the unique key, so a browser that signs in as another administrator moves its row instead of doubling it.
     */
    public function up(): void
    {
        if (! Schema::hasTable('admin_web_push_tokens')) {
            Schema::create('admin_web_push_tokens', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('admin_id')->index();
                $table->char('token_hash', 64)->unique();
                $table->text('token');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
    }
};
