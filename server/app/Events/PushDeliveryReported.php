<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * What a push really did: how many devices FCM accepted and how many it did not, for whoever asked to be told (a send options' `delivery_ref`:
 * an opaque string the sender chose, e.g. "feature:15"). The base keeps no list of the askers: a feature listens and reads its own refs.
 */
final class PushDeliveryReported
{
    use Dispatchable;

    public static function dispatchFor(?string $ref, int $sent, int $failed): void
    {
        if ($ref !== null && $ref !== '' && ($sent !== 0 || $failed !== 0)) {
            self::dispatch($ref, $sent, $failed);
        }
    }

    public function __construct(public readonly string $ref, public readonly int $sent, public readonly int $failed)
    {
    }
}
