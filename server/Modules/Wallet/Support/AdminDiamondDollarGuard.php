<?php

namespace Modules\Wallet\Support;

use App\Models\User;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;

/**
 * The second layer of the owner decision "an admin adds coins only" (11-13): whatever panel FORM saves a user, a diamond or dollar column of
 * that user never goes UP in that save. The first layer is the screens themselves (they refuse with 422 through
 * AdminBalanceAdjustment::refuseIncreases()); this one covers a form nobody has written yet.
 *
 * What it judges is the form's own write, nothing wider: the Encore form's `saving` hook (added to every form by Form::init) marks the model the
 * form is about to save, in the request's own attributes, and the model's `saving` event judges that very object and clears the mark on `saved`.
 * A save the SYSTEM makes inside a panel request (a host moved by the panel action: HostTermCloser -> HostEarningsService::calculateTarget
 * writes target_usd; gifts, exchanges, refunds) is not a form write and is never judged, even though a panel account is logged in. Why not
 * "any save while a panel account is logged in": that cannot tell the admin's input from the system's own bookkeeping, and it broke the transfer
 * of a host under the tiered target system. A panel ACTION with its own input is covered by its own screen's refusal (refuseIncreases).
 *
 * A raise is answered with the same 422 body the screens give (code `admin_increase_forbidden`, a translated message, the column in `errors`):
 * an HttpResponseException, so the admin sees it in the form, not an error page, and the form's transaction rolls back.
 */
final class AdminDiamondDollarGuard
{
    public const MARK = 'wallet.admin_form_user';

    /** the model events on User: registered on every boot (the dispatcher is the app's) */
    public static function register(): void
    {
        User::saving(static function (User $user): void {
            self::judge($user);
        });
        User::saved(static function (User $user): void {
            if (self::isMarked($user)) {
                request()->attributes->remove(self::MARK);
            }
        });
    }

    /** the hook every Encore form carries: it marks the model the form saves. Static callbacks of Form::init() outlive the app, so this is added once. */
    public static function registerFormHook(): void
    {
        static $added = false;
        if ($added) {
            return;
        }
        $added = true;
        \Encore\Admin\Form::init(static function (\Encore\Admin\Form $form): void {
            $form->saving(static function () use ($form): void {
                request()->attributes->set(self::MARK, $form->model());
            });
        });
    }

    public static function judge(User $user): void
    {
        if (! $user->exists || ! self::isMarked($user)) {
            return;
        }
        $deltas = [];
        foreach (AdminBalanceAdjustment::NO_INCREASE_COLUMNS as $column) {
            if (! $user->isDirty($column)) {
                continue;
            }
            $before = $user->getOriginal($column);
            $after = $user->getAttributes()[$column] ?? null;
            // a column that was NULL is zero (users.points is nullable: a NULL row raised to 99999 is a raise)
            $before ??= 0;
            if (is_numeric($before) && is_numeric($after)) {
                $deltas[$column] = (float) $after - (float) $before;
            }
        }
        if (($refusal = AdminBalanceAdjustment::refuseIncreases($deltas)) !== null) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException($refusal);
        }
    }

    private static function isMarked(User $user): bool
    {
        return request()->attributes->get(self::MARK) === $user;
    }
}
