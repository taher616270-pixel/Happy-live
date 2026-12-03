<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The first panel account of a new install: the `administrator` role holding the `*` permission, and a user in it that signs in with ADMIN_EMAIL.
 *
 * It exists only for a database with no panel account at all (admin_users empty); it never touches an account that is there, never
 * resets a password and never adds a role to one. There is no default e-mail or password: the e-mail is ADMIN_EMAIL (required), the password it comes from ADMIN_INITIAL_PASSWORD (at least 12
 * characters), or a random one is generated and shown once on the console (not written to a log or a file).
 *
 * The account is typed `employee`: the panel's sign-in gate only looks up that type. `admin:install` is this seeder too (the package's own
 * installer, which planted admin/admin, is replaced by App\Console\Commands\PlatformAdminInstall).
 */
class PlatformAdminSeeder extends Seeder
{
    private const ROLE_SLUG = 'administrator';

    private const MIN_LENGTH = 12;

    public function run(): void
    {
        if (DB::table('admin_users')->exists()) {
            return;
        }

        $email = $this->initialEmail();
        $password = $this->initialPassword();

        DB::transaction(function () use ($password, $email) {
            $roleId = DB::table('admin_roles')->where('slug', self::ROLE_SLUG)->value('id')
                ?: DB::table('admin_roles')->insertGetId([
                    'name' => 'Administrator',
                    'slug' => self::ROLE_SLUG,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            $userId = DB::table('admin_users')->insertGetId([
                'email' => $email,
                'password' => Hash::make($password['value']),
                'name' => 'Administrator',
                'type' => 'employee',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('admin_role_users')->updateOrInsert(
                ['role_id' => $roleId, 'user_id' => $userId],
                ['created_at' => now(), 'updated_at' => now()]
            );

            DB::table('admin_permissions')->updateOrInsert(
                ['slug' => '*'],
                ['name' => 'All permission', 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]
            );

            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', '*')->value('id')],
                ['created_at' => now(), 'updated_at' => now()]
            );
        });

        Admin::flushAllCachedPermissions();

        if ($password['generated']) {
            $this->command?->warn(
                "Platform admin created: e-mail '{$email}', password '{$password['value']}'. "
                . 'This is the only time it is shown: log in at /admin and change it (or set ADMIN_INITIAL_PASSWORD to choose it).'
            );
        } else {
            $this->command?->info("Platform admin created: e-mail '{$email}' (password from ADMIN_INITIAL_PASSWORD).");
        }
    }

    private function initialEmail(): string
    {
        $email = strtolower(trim((string) config('admin.initial_email', '')));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('ADMIN_EMAIL must be a valid e-mail address: it is what the first panel account signs in with. Set it in .env and run the seeder again.');
        }

        return $email;
    }

    /** @return array{value:string,generated:bool} */
    private function initialPassword(): array
    {
        $given = (string) config('admin.initial_password', '');

        if ($given === '') {
            return ['value' => Str::random(24), 'generated' => true];
        }

        if (mb_strlen($given) < self::MIN_LENGTH) {
            throw new \RuntimeException('ADMIN_INITIAL_PASSWORD must be at least ' . self::MIN_LENGTH . ' characters: refusing to create the platform admin with a weak password.');
        }

        return ['value' => $given, 'generated' => false];
    }
}
