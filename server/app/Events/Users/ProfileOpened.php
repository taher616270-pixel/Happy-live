<?php

declare(strict_types=1);

namespace App\Events\Users;

/**
 * $viewerId opened the profile of $userId. The base says it happened; a feature that remembers visits (who looked at whom) listens and
 * decides what to keep. $how is how the screen shows it: QUEUE (the v1 profile screen: written later by a job, once a day per visitor),
 * RECORD (the v2 screen: written now, the visited user is told) or LOG (the plain profile read: written silently).
 */
final class ProfileOpened
{
    public const QUEUE = 'queue';

    public const RECORD = 'record';

    public const LOG = 'log';

    public function __construct(
        public readonly int $viewerId,
        public readonly int $userId,
        public readonly string $how,
    ) {
    }
}
