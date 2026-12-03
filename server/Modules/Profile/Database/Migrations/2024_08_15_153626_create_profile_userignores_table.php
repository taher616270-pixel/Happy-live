<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // the like / ignore screens are gone and nothing reads or writes this table: a new server never gets it (a server that has it
        // keeps it; `appgo:drop-dead-tables` removes it)
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profile_user_ignores');
    }
};
