<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Support\RecoveryAllowance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ResetPanelRecoveryAllowance extends Command
{
    protected $signature = 'panel:recovery-reset {email} {--address=* : the owner\'s address, and a stranger\'s if known (repeatable)}';
    protected $description = 'Give a panel account back its password-recovery allowance after it was denied (see RecoveryAllowance)';

    public function handle(): int
    {
        $account = Admin::where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if (!$account) {
            $this->error('No such account.');

            return self::FAILURE;
        }

        $addresses = array_map('strval', (array) $this->option('address'));
        $cleared = RecoveryAllowance::reset((int) $account->id, (string) $account->email, $addresses);
        Log::error('panel recovery allowance reset by support', ['account_id' => $account->id, 'email' => $account->email, 'addresses' => $addresses, 'cleared' => $cleared]);
        $this->info("Cleared {$cleared} limiter keys and closed the account's open recovery codes. The owner can ask for a new code now.");

        return self::SUCCESS;
    }
}
