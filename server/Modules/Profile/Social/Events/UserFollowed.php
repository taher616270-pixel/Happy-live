<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Events;

/** $userId followed $receiverId (fired by FollowJob). A feature that keeps something per pair of users listens to it. */
final class UserFollowed
{
    public function __construct(
        public readonly int $userId,
        public readonly int $receiverId,
    ) {
    }
}
