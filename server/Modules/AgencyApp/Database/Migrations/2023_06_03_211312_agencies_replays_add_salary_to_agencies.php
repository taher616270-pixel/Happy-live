<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The agencies half of the base migration 2023_06_03_211311_add_salary_to_users (agencies.salary, dropped again by
 * 2025_08_17_081025_remove_salary_from_agencies_table). A base installed alone skipped it; this adds it right after the feature
 * created the table (BaseMigrationReplay: a no-op where the table was there first). The users half is the base's and is not repeated.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::onlyAfter('2023_06_03_211311_add_salary_to_users', '2022_11_30_034838_create_time_logs_table', function () {
            if (Schema::hasTable('agencies') && ! Schema::hasColumn('agencies', 'salary')) {
                Schema::table('agencies', function (Blueprint $table) {
                    $table->float('salary', 20, 2)->default(0);
                });
            }
        });
    }

    public function down(): void
    {
    }
};
