<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminResetPassword extends Command
{
    protected $signature = 'admin:reset-password {email? : Exact e-mail of the active platform employee account}';
    protected $description = 'Reset one active platform-admin password and print the new password once';

    public function handle(): int
    {
        $query = DB::table('admin_users')->where('type', 'employee')->whereNull('deleted_at');
        $email = $this->argument('email');

        if (is_string($email) && trim($email) !== '') {
            $email = mb_strtolower(trim($email));
            $query->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
        } else {
            $query->orderBy('id');
        }

        $admin = $query->first(['id', 'email']);
        if ($admin === null) {
            $this->error('No active platform employee account matched. No data was changed.');
            return self::FAILURE;
        }

        $password = Str::random(32);
        DB::table('admin_users')->where('id', $admin->id)->update([
            'password' => Hash::make($password),
            'updated_at' => now(),
        ]);

        $this->warn('ADMIN PASSWORD RESET: email=' . $admin->email);
        $this->warn('NEW ADMIN PASSWORD (shown once): ' . $password);
        $this->warn('Copy it now and sign in at /admin.');
        return self::SUCCESS;
    }
}
