<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Admin\Support;

use Encore\Admin\Form;

/**
 * The charge switch of the platform admin's shared user form (/admin/free-users, /admin/family-users), drawn in the
 * place the forms leave for the features (UserFormFields). Moved from the base's form as it was.
 */
final class ChargeFormFields
{
    public static function apply(Form $form, string $screen): void
    {
        $form->switch('charge_status', __('charge status'))->states([
            'on' => ['value' => 1, 'text' => 'open', 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => 'close', 'color' => 'default'],
        ]);
    }
}
