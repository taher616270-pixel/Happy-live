<?php

namespace Modules\AgencyApp\Services\Diamonds;

/**
 * What DiamondCredit tells the caller about ONE receiver. `kind` is the currency the diamonds landed in
 * ('diamond_user' = exchangeable for coins, 'diamond_host' = the host's, feeds the target). `replayed` is true when the
 * same key already credited this receiver: nothing moved this time and `ledgerId` is the original line.
 */
final class DiamondReceipt
{
    public const KIND_USER = 'diamond_user';

    public const KIND_HOST = 'diamond_host';

    public function __construct(
        public readonly int $userId,
        public readonly string $kind,
        public readonly int $ledgerId,
        public readonly bool $replayed,
    ) {
    }
}
