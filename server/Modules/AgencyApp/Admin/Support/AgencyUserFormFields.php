<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Admin\Support;

use Encore\Admin\Form;
use Modules\AgencyApp\Support\Roles\UserRoles;

/**
 * What the agencies add to the platform admin's user forms ('users' and the shared one of /admin/free-users and /admin/family-users), in the
 * place the forms leave for the features (UserFormFields). Moved from the base's forms as they were:
 *
 *  - no diamonds: the form's user_diamond field and its hidden oldDiamondValue are gone (owner 11-13, the administrator adds coins only),
 *    and a posted one is ignored;
 *  - the earnings-transfer switch;
 *  - the user's roles, read only (owner 11-14: a host, a host agency's owner, a charge agency's owner and a BD are separate roles, each
 *    changed on its own screen). The user type select and its rules are gone: users.type_user is a label written by UserRoles::sync alone,
 *    and a posted one is ignored on every users form.
 */
final class AgencyUserFormFields
{
    public static function apply(Form $form, string $screen): void
    {
        // the label of the roles is never taken from a form (a posted value of a declared or an undeclared field)
        $form->ignore(['type_user']);

        if ($screen === 'portal-users') {
            return;
        }

        // owner 11-13: the administrator adds coins only. No diamonds field on a users form, and a posted one (or its old hidden copy) is
        // dropped before the model is filled: it added the typed number to a host's diamonds of the month (the target, then the pay in
        // dollars) and set a plain user's total_diamond_received, with no ledger line
        $form->ignore(['user_diamond', 'oldDiamondValue', 'oldDiamoundValue']);

        if ($screen === 'shared-users') {
            $form->switch('earnings_transfer_enabled', __('earnings_transfer_enabled'))->states([
                'on' => ['value' => 1, 'text' => 'open', 'color' => 'primary'],
                'off' => ['value' => 0, 'text' => 'close', 'color' => 'default'],
            ]);

            self::rolesReadOnly($form);
        }
    }

    /** the user's roles, shown and never written (the field's column is ignored: a posted value changes nothing) */
    public static function rolesReadOnly(Form $form): void
    {
        $form->display('type_user', __('agencyapp::admin.roles'))->with(function () {
            $names = $this->getKey() === null ? [] : UserRoles::of((int) $this->getKey())->names();
            $labels = array_map(fn (string $role): string => e(__('agencyapp::admin.role_' . $role)), $names);

            return $labels === [] ? e(__('agencyapp::admin.role_none')) : implode(' · ', $labels);
        })->help(__('agencyapp::admin.roles_help'));
        $form->ignore(['type_user']);
    }
}
