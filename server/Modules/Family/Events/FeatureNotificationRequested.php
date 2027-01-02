<?php

declare(strict_types=1);

namespace Modules\Family\Events;

/**
 * A job asks the family listener to send one of its notifications. The event carries only plain data (a kind and its
 * payload); the listener turns it into the push / official message.
 *
 * Features and kinds: 'families' / 'level-upgrade' ['family_id' => int].
 */
final class FeatureNotificationRequested
{
    /** @param array<string,mixed> $payload */
    public function __construct(
        public readonly string $feature,
        public readonly string $kind,
        public readonly array $payload = [],
    ) {
    }
}
