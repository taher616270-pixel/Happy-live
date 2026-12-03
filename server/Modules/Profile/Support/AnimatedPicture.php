<?php

declare(strict_types=1);

namespace Modules\Profile\Support;

use App\Models\User;
use App\Services\Media\MediaTypeDetector;
use App\Support\FeatureCalls;
use Illuminate\Http\UploadedFile;

/**
 * The one rule for a picture a person puts on his profile (the avatar and the cover gallery): an animated one is a VIP privilege (22).
 * "Animated" is read from the file's bytes by MediaTypeDetector::isAnimated (any gif, an animated webp, an apng, a video, an svga, an
 * animated svg, anything unreadable), never from a name or a mime the client sent. Without the vip feature nobody holds the privilege.
 */
final class AnimatedPicture
{
    public const PRIVILEGE = 22;

    public static function refusedFile(User $user, UploadedFile $file): bool
    {
        return MediaTypeDetector::isAnimated($file) && !self::holds($user);
    }

    public static function refusedBytes(User $user, string $bytes): bool
    {
        return MediaTypeDetector::isAnimatedBytes($bytes) && !self::holds($user);
    }

    private static function holds(User $user): bool
    {
        return (bool) FeatureCalls::call('vip.privilege_has', false, $user, self::PRIVILEGE);
    }
}
