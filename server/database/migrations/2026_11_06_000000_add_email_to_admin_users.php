<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A panel account signs in with its e-mail (lower case, unique). The existing employees are moved over: a username that is an
     * e-mail address becomes the e-mail; the first employee with none takes ADMIN_EMAIL when the install names one. The username
     * column stays (the portals' accounts sign in with it); an employee's username is its e-mail from now on (Admin::saving).
     */
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsTableColumns.php');

        \Database\Migrations\Support\AddsTableColumns::add('admin_users', [
            'email' => 'varchar(190) NULL DEFAULT NULL',
        ]);

        if (! Schema::hasTable('admin_users') || ! Schema::hasColumn('admin_users', 'email')) {
            return;
        }

        if (! self::hasUniqueEmailIndex()) {
            DB::statement('ALTER TABLE `admin_users` ADD UNIQUE INDEX `admin_users_email_unique` (`email`)');
        }

        $taken = DB::table('admin_users')->whereNotNull('email')->pluck('email')->map(fn ($e) => strtolower((string) $e))->all();
        $taken = array_flip($taken);

        $employees = DB::table('admin_users')->whereNull('email')->where(fn ($q) => $q->where('type', 'employee')->orWhereNull('type'))
            ->orderBy('id')->get(['id', 'username']);

        foreach ($employees as $row) {
            $candidate = strtolower(trim((string) $row->username));
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL) && ! isset($taken[$candidate])) {
                DB::table('admin_users')->where('id', $row->id)->whereNull('email')->update(['email' => $candidate]);
                $taken[$candidate] = true;
            }
        }

        $first = strtolower(trim((string) config('admin.initial_email', '')));
        if ($first !== '' && filter_var($first, FILTER_VALIDATE_EMAIL) && ! isset($taken[$first])) {
            $id = DB::table('admin_users')->whereNull('email')->where(fn ($q) => $q->where('type', 'employee')->orWhereNull('type'))->orderBy('id')->value('id');
            if ($id !== null) {
                DB::table('admin_users')->where('id', $id)->whereNull('email')->update(['email' => $first]);
            }
        }
    }

    public function down(): void
    {
    }

    private static function hasUniqueEmailIndex(): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::raw('DATABASE()'))->where('table_name', 'admin_users')->where('index_name', 'admin_users_email_unique')->exists();
    }
};
