<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reports a person files against another person from his profile: the kind, the words and an optional picture.
 * The feature's own table (the report used to live in the user-safety component, which is gone).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_profile__reports')) {
            return;
        }

        Schema::create('f_profile__reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reporter_id');
            $table->unsignedBigInteger('reported_user_id');
            $table->string('type', 40);
            $table->text('details');
            $table->string('image')->nullable();
            $table->timestamps();

            $table->index(['reporter_id', 'created_at'], 'profile_reports_reporter_index');
            $table->index('reported_user_id', 'profile_reports_reported_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_profile__reports');
    }
};
