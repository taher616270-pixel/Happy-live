<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * The throwaway "see the panel as this role" accounts (admin_users.is_preview) were kept as rows when the column was dropped
 * (2026_11_06_000200_drop_preview_from_admin_users); their ids are in the backup table that migration wrote. A kept row must not be
 * a way in: its password is replaced by an unusable one, its remember-me token and every session of it are gone, and it holds no
 * sign-in e-mail. If ADMIN_EMAIL (2026_11_06_000000_add_email_to_admin_users) landed on one of them, the address moves to the first
 * real employee that has none - a preview account must never be the install's administrator.
 *
 * No row is deleted (an operator decides that by hand). A new migration, not an edit of the two above, because they may already have
 * run on a server.
 */
return new class extends Migration
{
    private const BACKUP = 'admin_users_is_preview_backup_20261106';

    public function up(): void
    {
        if (! Schema::hasTable('admin_users') || ! Schema::hasTable(self::BACKUP)) {
            return;
        }

        $ids = DB::table('admin_users_is_preview_backup_20261106')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return;
        }

        $held = DB::table('admin_users')->whereIn('id', $ids)->whereNotNull('email')->pluck('email')->map(fn ($e) => strtolower((string) $e))->all();

        foreach ($ids as $id) {
            DB::table('admin_users')->where('id', $id)->update([
                'password' => Hash::make(bin2hex(random_bytes(32))),
                'remember_token' => null,
                'email' => null,
            ]);
        }

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
        }

        $first = strtolower(trim((string) config('admin.initial_email', '')));
        if ($first !== '' && in_array($first, $held, true) && ! DB::table('admin_users')->where('email', $first)->exists()) {
            $real = DB::table('admin_users')->whereNull('email')->whereNotIn('id', $ids)
                ->where(fn ($q) => $q->where('type', 'employee')->orWhereNull('type'))->orderBy('id')->value('id');
            if ($real !== null) {
                DB::table('admin_users')->where('id', $real)->whereNull('email')->update(['email' => $first]);
            }
        }
    }

    public function down(): void
    {
    }
};
