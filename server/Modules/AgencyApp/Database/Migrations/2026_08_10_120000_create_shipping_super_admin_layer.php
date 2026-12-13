<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The coin balance for every admin-side actor (country manager, sub admin,
        // shipping super admin) lives on admin_users.di. The original
        // add_di_to_admin_users migration left the column commented out, yet the
        // country-manager charge path already reads/writes admin_users.di. Add it
        // here — guarded — so the column exists exactly once regardless of ordering.
        if (!Schema::hasColumn('admin_users', 'di')) {
            Schema::table('admin_users', function (Blueprint $table) {
                $table->bigInteger('di')->default(0)->nullable()->comment('coin balance (diamonds)');
            });
        }
    }

    public function down(): void
    {
        // shipping_admin_transactions belongs to payment_gateways now: its own migration creates and keeps it
        // di is left in place: it is shared with the country-manager path and
        // predates this layer, so dropping it here would break unrelated features.
    }
};
