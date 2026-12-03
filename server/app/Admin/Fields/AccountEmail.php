<?php

namespace App\Admin\Fields;

use Encore\Admin\Form;
use Illuminate\Validation\Rule;

/**
 * The sign-in e-mail of a panel account, on every form that writes one (the platform's staff, a portal's sub-accounts, the
 * positions' accounts, the settings page): one field, one rule set, one spelling. The address is kept in lower case and cannot
 * repeat among the panel's accounts.
 */
final class AccountEmail
{
    /** the e-mail box of an account form; $form is the form of any model on admin_users */
    public static function add(Form $form): void
    {
        $form->text('email', __('Email'))
            ->help(__('The address this person types to sign in to the panel. It cannot repeat.'))
            ->rules((new self())->ruleSet());

        // the lookup of every sign-in gate compares the lower-case spelling
        $form->saving(function (Form $form) {
            $email = $form->email;
            if (is_string($email)) {
                $form->email = mb_strtolower(trim($email));
            }
        });
    }

    /**
     * Encore binds a rule closure to the field with Closure::call(), which a closure made in a static method refuses (it is static
     * itself): it is made here, in an instance method.
     */
    private function ruleSet(): \Closure
    {
        return function ($form) {
            return \App\Admin\Fields\AccountEmail::rules($form->isCreating() ? null : $form->model()?->getKey());
        };
    }

    /** @return array<int, mixed> */
    public static function rules(int|string|null $ignoreId = null): array
    {
        $connection = (string) config('admin.database.connection');
        $table = (string) config('admin.database.users_table');
        $unique = Rule::unique($connection !== '' ? "{$connection}.{$table}" : $table, 'email');

        if ($ignoreId !== null) {
            $unique->ignore($ignoreId);
        }

        return ['required', 'string', 'email:rfc', 'max:190', $unique];
    }
}
