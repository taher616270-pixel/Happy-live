<?php

namespace Modules\Wallet\Support;

use App\Models\User;

/** The avatar, name link and UID of a user in a grid cell of the wallet screens. */
final class UserCell
{
    public static function html(?User $user): string
    {
        $name = e($user?->name ?? '');
        $uid = e($user?->uid ?? '');
        $defaultImage = asset('images/businessman-icon.jpg');
        $url = getImagePath(\App\Support\Avatar::of($user) ?? null) ?? $defaultImage;

        if (! isImageExists($url)) {
            $url = $defaultImage;
        }

        $image = handleShowImageWithTypes($user->id ?? 0, $url, 40, 40);
        $showUrl = $user ? url("admin/users/{$user->id}") : '#';

        return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    $image
                    <div>
                       <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                         <span style='text-decoration: underline; cursor: pointer;'>$name</span>
                        </a>
                        <span style='color: var(--text-muted); font-size: smaller;'>UID: $uid</span>
                    </div>
                </div>
            ";
    }
}
