<?php

declare(strict_types=1);

namespace App\Observers;

use App\Support\Account\AccountForfeiters;

/**
 * A panel account (an admin_users row: a BD is one) is being deleted: what it holds as a BD is recorded as the app's profit first
 * (the settlers of subject 'bd' take the admin_users id and answer nothing for an account that is no BD). Observed on both models of the table
 * (App\Models\Admin and the configured Encore users model, which the REST form deletes through). The settlers run in the delete's transaction; one
 * that refuses (AccountForfeitRefused) stops the delete. The wider AdminUserDeleting event (an agency's cleanup, ...) is NOT sent from here: only the
 * Delete button sends it, as before.
 */
final class PanelAccountObserver
{
    public function deleting($admin): void
    {
        app(AccountForfeiters::class)->run('bd', (int) $admin->getKey());
    }
}
