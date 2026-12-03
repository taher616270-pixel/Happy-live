<?php

declare(strict_types=1);

namespace Modules\Chat\Events;

final class SharedToChats
{
    public function __construct(
        public readonly string $type,
        public readonly int $targetId,
        public readonly int $count,
        public readonly int $sharerId,
    ) {
    }
}
