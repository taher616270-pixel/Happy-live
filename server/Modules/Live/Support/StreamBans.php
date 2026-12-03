<?php

declare(strict_types=1);

namespace Modules\Live\Support;

use App\Models\User;
use App\Services\BanGuard;
use App\Support\BanRestrictions;
use Modules\Live\Models\LiveStream;

/**
 * The bans of the live broadcast: the restrictions a panel operator can set (watch any stream, open one). The ban engine of the base is
 * general; it learns these from this class, registered by the live provider.
 */
final class StreamBans
{
    public const ENTER_STREAMS = 'enter_streams';

    public const OPEN_STREAM = 'open_stream';

    public static function register(): void
    {
        BanRestrictions::register('live', self::ENTER_STREAMS, ['icon' => 'fa-eye-slash', 'label' => 'watching live streams', 'help' => 'Blocks the user from watching any live stream.']);
        BanRestrictions::register('live', self::OPEN_STREAM, ['icon' => 'fa-video-slash', 'label' => 'starting a live stream', 'help' => 'Blocks the user from starting a live stream.']);
    }

    /** The restriction that stops this user joining this stream: his own stream is "opening one", anyone else's is "watching". */
    public static function entryRestriction(BanGuard $guard, User $user, LiveStream $stream): ?array
    {
        $opening = (int) $stream->owner_id === (int) $user->id;

        return $guard->restriction($user, $opening ? self::OPEN_STREAM : self::ENTER_STREAMS);
    }
}
