<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_levels__medal_progress')) {
            return;
        }

        // the level of each ladder already told to the medals, per user: the medals add progress, so the feature tells them only what is new
        Schema::create('f_levels__medal_progress', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->string('kind', 40);
            $table->unsignedInteger('fed')->default(0);
            $table->timestamp('updated_at')->nullable();
            $table->primary(['user_id', 'kind']);
        });
    }
};
