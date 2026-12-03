<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-09-02: "طبّق عليه سيستم السحب اللي عندنا" — a BD withdraws his
 * dollars through this SAME table and the SAME admin approve/reject screen as
 * a user or a host agency, not through a path written for him alone.
 *
 * `bd_id` is the discriminator, exactly as `agency_id` is for an agency
 * withdrawal (2026_08_31_240000): NULL means the request is not a BD's, and
 * every existing row stays NULL and behaves exactly as before.
 *
 * user_id becomes NULLable
 * ------------------------
 * A BD is an `admin_users` row (App\Models\Bd::$table), not a `users` row, and
 * his optional link to an app account (admin_users.app_id) is explicitly NOT a
 * money identity: WalletHelper::addAllBalancesByDiffs stopped crediting that
 * account on 2026-08-29 precisely because "the link is optional, so whether it
 * happened at all depended on a field that means nothing to the money". Writing
 * app_id into user_id would resurrect that bug, so a BD withdrawal carries
 * user_id = NULL and names its requester through bd_id alone.
 *
 * Done with a raw ALTER rather than ->change(): user_id carries a foreign key,
 * and doctrine/dbal's change() drops and recreates such a column. Only the
 * nullability moves; the type (bigint unsigned) and the FK to users are
 * untouched, and NULL is permitted by a foreign key.
 *
 * Width trap (the same one 2026_08_31_240000 documents for agencies.id):
 * admin_users.id is `increments('id')` in laravel-admin's own migration
 * (vendor/encore/laravel-admin/database/migrations/2016_01_04_173148_create_admin_tables.php),
 * i.e. INT UNSIGNED and not BIGINT. unsignedBigInteger here would fail the FK
 * below with "Foreign key constraint is incorrectly formed" (errno 150).
 *
 * Nullable + ON DELETE SET NULL, matching agency_id and
 * payment_withdraw_type_id: deleting a BD never cascade-deletes a historical
 * payout record.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_withdrawals')) {
            return;
        }

        if (!Schema::hasColumn('user_withdrawals', 'bd_id')) {
            Schema::table('user_withdrawals', function (Blueprint $table) {
                $table->unsignedInteger('bd_id')->nullable()->after('user_id');
                if (Schema::hasTable('admin_users')) {
                    $table->foreign('bd_id')
                        ->references('id')->on('admin_users')
                        ->nullOnDelete();
                }
            });
        }

        if ($this->userIdIsRequired()) {
            DB::statement('ALTER TABLE `user_withdrawals` MODIFY `user_id` BIGINT UNSIGNED NULL');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('user_withdrawals')) {
            return;
        }

        // Only reinstate NOT NULL when no BD row depends on user_id being NULL,
        // otherwise the ALTER would rewrite real payout rows to user_id = 0.
        if (!$this->userIdIsRequired()
            && DB::table('user_withdrawals')->whereNull('user_id')->doesntExist()) {
            DB::statement('ALTER TABLE `user_withdrawals` MODIFY `user_id` BIGINT UNSIGNED NOT NULL');
        }

        if (!Schema::hasColumn('user_withdrawals', 'bd_id')) {
            return;
        }

        $hasForeign = collect(Schema::getForeignKeys('user_withdrawals'))
            ->contains(fn ($fk) => in_array('bd_id', $fk['columns'], true));

        Schema::table('user_withdrawals', function (Blueprint $table) use ($hasForeign) {
            if ($hasForeign) {
                $table->dropForeign(['bd_id']);
            }
            $table->dropColumn('bd_id');
        });
    }

    private function userIdIsRequired(): bool
    {
        $column = collect(Schema::getColumns('user_withdrawals'))
            ->firstWhere('name', 'user_id');

        return $column !== null && ($column['nullable'] ?? false) === false;
    }
};
