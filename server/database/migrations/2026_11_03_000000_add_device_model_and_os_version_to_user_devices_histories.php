<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a device is (brand + model) and the system it runs: both optional, an old app does not send them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_devices_histories', function (Blueprint $table) {
            if (! Schema::hasColumn('user_devices_histories', 'device_model')) {
                $table->string('device_model', 120)->nullable();
            }
            if (! Schema::hasColumn('user_devices_histories', 'os_version')) {
                $table->string('os_version', 40)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_devices_histories', function (Blueprint $table) {
            foreach (['device_model', 'os_version'] as $column) {
                if (Schema::hasColumn('user_devices_histories', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
