<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ledger of the upgrade tasks a feature declares (slots.data.upgrade_tasks): one row when a task has returned, so it is never run again for that
     * feature. ran_at is a datetime on purpose: the first NOT NULL timestamp of a table is given an automatic ON UPDATE by MariaDB.
     */
    public function up(): void
    {
        if (Schema::hasTable('feature_upgrade_tasks')) {
            return;
        }

        Schema::create('feature_upgrade_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('feature_slug', 64);
            $table->string('task', 191);
            $table->unsignedInteger('result')->default(0);
            $table->dateTime('ran_at');
            $table->unique(['feature_slug', 'task'], 'feature_upgrade_tasks_slug_task_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_upgrade_tasks');
    }
};
