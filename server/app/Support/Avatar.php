<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The picture of a user, as the base asks for it: whichever feature keeps pictures answers it (UserPayload 'avatar'), so a base without one has no
 * picture and every caller falls back to what it already did when a user had none (an empty string, the default image, no image in a push).
 *
 * The path comes back as stored (what the picture row holds); a caller that needs a URL runs it through getImagePath() as it always did.
 */
final class Avatar
{
    public static function of(?object $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $path = UserPayload::value($user, 'avatar', $user, null);

        return is_string($path) && $path !== '' ? $path : null;
    }
}
