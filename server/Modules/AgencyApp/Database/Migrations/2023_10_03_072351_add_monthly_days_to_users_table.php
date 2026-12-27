<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMonthlyDaysToUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // guarded (11-14): a server whose users already carry these columns from the old single app, with no line of this migration
        // in `migrations` (appgo-test, Meow Live, the clients), refused the whole agencies install with 1060 Duplicate column
        $missing = array_values(array_filter(['today_days', 'monthly_days', 'total_days'], fn (string $column) => ! Schema::hasColumn('users', $column)));
        if ($missing === []) {
            return;
        }
        Schema::table('users', function (Blueprint $table) use ($missing) {
            foreach ($missing as $column) {
                $table->smallInteger($column)->default(0);
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('today_days');
            $table->dropColumn('monthly_days');
            $table->dropColumn('total_days');
        });
    }
}
