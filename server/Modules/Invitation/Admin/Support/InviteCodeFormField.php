<?php

declare(strict_types=1);

namespace Modules\Invitation\Admin\Support;

use Encore\Admin\Form;

/**
 * The "show invite code" switch of the platform admin's shared user form (/admin/free-users, /admin/family-users), drawn in the place the
 * forms leave for the features (UserFormFields). Moved from the base's form as it was.
 */
final class InviteCodeFormField
{
    public static function apply(Form $form, string $screen): void
    {
        $form->switch('userSetting.show_invite_code', __('show invite code'))->states([
            'on' => ['value' => 1, 'text' => 'open', 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => 'close', 'color' => 'default'],
        ]);
    }
}
