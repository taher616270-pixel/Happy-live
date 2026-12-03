<?php

namespace Modules\Banners\Events;

/**
 * A request for a banner placement was approved and the banner is on show. Fired AFTER the decision committed, never inside it.
 *
 * Banners knows nobody who listens: whoever filed and paid for the request (today the country portal) hears it and does its own
 * part - telling the requester. Without a listener nothing happens, and the decision stands.
 */
final class BannerRequestApproved
{
    public function __construct(
        public readonly int $requestId,
        public readonly int $bannerId,
        /** the admin_users id the request was filed under */
        public readonly int $requesterId,
        /** what the requester paid for it, in coins */
        public readonly int $coinsPaid,
        public readonly int $hours,
        /** the placement the request asked for, as it was filed (display_ + the place) */
        public readonly string $placement,
        public readonly int $decidedById,
        public readonly string $decidedByName,
        public readonly string $decidedAt,
    ) {
    }
}
