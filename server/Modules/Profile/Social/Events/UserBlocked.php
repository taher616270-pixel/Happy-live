<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Events;

/**
 * $blockerId put $blockedId on the social block list. Dispatched INSIDE the transaction that saves the block row, so what a listener
 * deletes is saved with the block or not at all; a listener that recounts something waits for the commit (DB::afterCommit).
 */
final class UserBlocked
{
    public function __construct(
        public readonly int $blockerId,
        public readonly int $blockedId,
    ) {
    }
}
