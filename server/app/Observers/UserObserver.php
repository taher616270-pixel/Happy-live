<?php

namespace App\Observers;

use App\Models\User;
use App\Models\UserSetting;

class UserObserver
{
    /**
     * Handle the User "created" event.
     *
     * @param \App\Models\User $user
     * @return void
     */
    public function created(User $user)
    {
        // base.user_created: the rows a feature keeps about every user (the profile feature's profile row) are written here, in the insert's transaction
        event(new \App\Events\Users\UserCreated((int) $user->getKey()));

        // the switches of the installed features start at the value their column declares (UserSettingColumns)
        UserSetting::create(['user_id' => $user->id] + \App\Support\UserSettingColumns::defaults());

        // PORT-EV1 base.user_registered: after the commit, so no listener acts on a signup that rolled back
        $registered = new \App\Events\Users\UserRegistered((int) $user->getKey(), self::registrationSource($user));
        \App\Support\AfterCommit::guarded(fn () => event($registered), 'UserRegistered listener failed after commit', ['user_id' => $user->getKey()]);
    }

    private static function registrationSource(User $user): ?string
    {
        // the columns each installed sign-in method registers (column => source), then the base's own
        foreach (\App\Support\UserPayload::extras(null, 'registration_sources', $user) + ['email' => 'email'] as $column => $source) {
            if (! empty($user->getAttribute($column))) {
                return $source;
            }
        }

        return null;
    }

    /**
     * UD-1: features clean their own rows about this user here (they can still read them), instead of this observer
     * naming them. A soft delete fires it here; a hard one in forceDeleting(), which Laravel runs before deleting().
     */
    public function deleting(User $user): void
    {
        if (! $user->isForceDeleting()) {
            $this->settleBalances($user);
            event(new \App\Events\Users\UserDeleting((int) $user->getKey(), false)); // a hard delete fired it in forceDeleting(), before its own cleanup
        }
    }

    /** what the account holds becomes the app's profit, recorded, before anything else runs: a settler that fails (or a feature that keeps balances and is off) refuses the delete (AccountForfeitRefused) */
    private function settleBalances(User $user): void
    {
        app(\App\Support\Account\AccountForfeiters::class)->run('user', (int) $user->getKey());
    }

    /** a late credit that landed on the deleted row comes back with the restore: the account is restored with nothing (the owner's rule), the credit is recorded */
    public function restoring(User $user): void
    {
        $this->settleBalances($user);
    }

    /** UD-1 base.user_deleted: after the commit, so no listener acts on a delete that rolled back */
    public function deleted(User $user): void
    {
        $event = new \App\Events\Users\UserDeleted((int) $user->getKey(), $user->isForceDeleting());
        \Illuminate\Support\Facades\DB::afterCommit(function () use ($event) {
            event($event);
            // a deleted account keeps no open socket (its tokens went with it)
            \App\Services\RealtimeGate::terminate($event->userId);
        });
    }

    public function forceDeleting(User $user): void
    {
        $this->settleBalances($user);
        event(new \App\Events\Users\UserDeleting((int) $user->getKey(), true)); // UD-1: before the rows go
    }

    public function saving(User $user)
    {
        if (!$user->enableSaving) return;

        try {
            if ($user->status == 0) {
                $user->tokens()->delete();
            }
        } catch (\Illuminate\Database\QueryException $e) {
        }
    }
}
