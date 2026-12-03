<?php

namespace Modules\Banners\Events;

/**
 * A request for a banner placement was rejected. Fired AFTER the decision committed, never inside it.
 *
 * $coinsPaid is what the requester had paid for this round, told for the record (the bell of the country, a report). Banners moves no coin and a
 * rejection gives none back, to anybody (owner 2026-11-12): a listener of this event must not credit a wallet. The event is dispatched once per decision.
 */
final class BannerRequestRejected
{
    public function __construct(
        public readonly int $requestId,
        public readonly int $bannerId,
        /** the admin_users id the request was filed under */
        public readonly int $requesterId,
        /** what the requester had paid for it, in coins: told for the record, nothing is given back */
        public readonly int $coinsPaid,
        public readonly int $hours,
        public readonly string $placement,
        public readonly int $decidedById,
        public readonly string $decidedByName,
        /** when this decision was taken (Y-m-d H:i:s.u): with $requestId it names THIS rejection among the ones a resent request can have */
        public readonly string $decidedAt,
        /** which payment this rejection gives back: 1 for the first, +1 for each time the request was sent again and paid for again */
        public readonly int $paidRound = 1,
        /** whose wallet paid ('country'|'region') and its id, as it was when it paid; null on a request filed before this was recorded */
        public readonly ?string $payerType = null,
        public readonly ?int $payerId = null,
    ) {
    }
}
