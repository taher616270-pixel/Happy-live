<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class DeleteTrashedUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:delete-trashed-users';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // the accounts whose restore period (the panel's setting, 60 days by default) is over
        $trashedUsers = \App\Support\Account\DeletedAccount::expired()->get();

        // the feature that keeps the balances is not installed: nothing can record what an account gives up, so no account is removed this run
        // (installed but switched off: each account is kept by its own refusal below, the call has no owner that answers)
        if (! \App\Support\FeatureSwitchModules::featureInstalled('wallet')) {
            $this->error('The feature that keeps the balances is switched off or not installed: no account was removed, switch it on and run this again.');

            return;
        }
        $deleted = $this->sweep($trashedUsers);
       $this->info("Permanently deleted {$deleted} user(s).");
    }

    /**
     * removes these accounts one by one and returns how many went. An account whose balances cannot be recorded (the call fails, or a settler refuses)
     * is kept for the next run, logged and reported, and the rest still go: one refusal never stops the sweep.
     *
     * @param iterable<\App\Models\User> $accounts
     */
    public function sweep(iterable $accounts): int
    {
        $deleted = 0;
        foreach ($accounts as $item) {
            // what the account still holds is recorded as given up BEFORE the row goes (the feature that keeps the balances answers; none installed = nothing to record).
            // A failure keeps the account for the next run: money is never removed without its record.
            try {
                \App\Support\FeatureCalls::require('wallet.forfeit_account', (int) $item->getKey());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('account forfeit failed, the account is kept', ['user_id' => $item->getKey(), 'error' => $e->getMessage()]);
                $this->error("Kept user {$item->getKey()}: its balances could not be recorded as given up.");

                continue;
            }
            // the delete records whatever is left (UserObserver); a refusal keeps the account for the next run
            try {
                app(\App\Support\Account\AccountForfeiters::class)->as('sweep', (int) $item->getKey(), fn () => $item->forceDelete());
            } catch (\App\Support\Account\AccountForfeitRefused $e) {
                \Illuminate\Support\Facades\Log::error('account delete refused, the account is kept', ['user_id' => $item->getKey(), 'error' => $e->getMessage()]);
                $this->error("Kept user {$item->getKey()}: " . $e->getMessage());

                continue;
            }
            $deleted++;
        }

        return $deleted;
    }
}
