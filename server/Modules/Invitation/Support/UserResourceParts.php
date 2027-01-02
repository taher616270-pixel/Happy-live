<?php

namespace Modules\Invitation\Support;

use App\Models\User;
use App\Support\UserPayload;
use App\Support\UserSettingColumns;

/** The invite-code switch of the user answers (me, the panel's user): the base resources read it off the user's settings; same values, no key without this feature. */
final class UserResourceParts
{
    public static function register(): void
    {
        // the switch lives on the user's settings row: a new row starts at its default, the app's settings answer shows the code from it
        UserSettingColumns::enable('invite_code');
        UserPayload::extend('app_setting', 'invite_code', function (User $user): array {
            // the setting that stops the invitation code hides it for everybody; otherwise the person's own switch decides
            $stopped = \App\Support\FeatureCalls::call('invite_code.stopped', 0) == 1;

            return ['hide_invite' => $stopped || ($user->userSetting && $user->userSetting->show_invite_code == 1)];
        });
        UserPayload::extend('my_data', 'invite_code', fn (User $user): array => [
            'show_invite_code' => ! (getSettingCash('invite_code') ?? 0) && ($user->userSetting?->show_invite_code ?? false),
        ]);
        UserPayload::extend('show_user', 'invite_code', fn (User $user): array => ['show_invite_code' => @$user->userSetting->show_invite_code]);
    }
}
