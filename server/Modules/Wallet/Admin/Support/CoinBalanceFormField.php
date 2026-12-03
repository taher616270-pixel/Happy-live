<?php

declare(strict_types=1);

namespace Modules\Wallet\Admin\Support;

use App\Models\User;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;

/**
 * The coin balance on the panel's user forms, in the place the forms leave for the features (UserFormFields).
 *
 * `coin_balance` is read-only on those screens, and that is enforced where the write happens rather than where the input is drawn. Encore
 * writes any DECLARED field whose column turns up in the request body (Form::prepareUpdate), and a disable()d input is markup, not a guard:
 * a hand-built PUT carrying coin_balance=999999 set the balance to 999999 - no lock, no delta, no ledger row. ignore() strips the name in
 * Form::prepare(), ahead of every saving() hook, so neither a crafted body nor any interleaving can put an absolute balance in the UPDATE.
 * Editing only: a create has no row to race and no balance to erase. Coins are corrected from the Users Setting screen, which applies a
 * delta the database evaluates against the row it finds.
 *
 * The balance readout on the shared-users form is shown to the roles holding `wallet.view-coin-balance` (it was shown to admin accounts number 1
 * and 2 only). It never wrote anything.
 *
 * The hidden oldCoinBalance is kept although nothing reads it any more: forms opened earlier still post it, and UserObserver::saving()
 * drops it before the UPDATE.
 */
final class CoinBalanceFormField
{
    /** the declared permission that shows the balance readout on the shared-users form (the wallet's feature.json); the super admin has every one */
    public const VIEW_PERMISSION = 'wallet.view-coin-balance';

    public static function mayViewBalance(): bool
    {
        $admin = Admin::user();

        return $admin !== null && ($admin->can(self::VIEW_PERMISSION) || $admin->can('*'));
    }

    public static function apply(Form $form, string $screen): void
    {
        $old = null;

        if ($form->isEditing()) {
            $userId = $screen === 'users' ? request()->route('user') : request()->segment(3);
            $old = User::findOrFail($userId)->getOriginal('coin_balance');
            $form->ignore('coin_balance');
            $form->hidden('oldCoinBalance')->default($old);
        }

        if ($screen === 'shared-users' && self::mayViewBalance()) {
            // ignore('coin_balance') also makes Form::setFieldValue() skip fill() for this column, so the balance is placed on the field
            // directly. It is a readout, not an input: nothing here writes a balance.
            $form->number('coin_balance', __('Coins'))->default(0)->disable()
                ->value($form->isEditing() ? (int) $old : 0);
        }
    }
}
