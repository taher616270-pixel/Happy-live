<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use App\Support\FeatureCalls;

/**
 * A host agency's own wallet belongs to the agencies feature. This feature asks it through feature calls. What it reads answers
 * "nothing available" when that feature is absent; what it WRITES (reserve, settle, adjust) fails closed: a hold or a debit that
 * nobody can make must stop the money step that depends on it, never be skipped while the coins are still given.
 */
final class HostAgencyWallet
{
    public static function available(int $agencyId): float
    {
        return (float) FeatureCalls::call('host_agency_wallet.available', 0.0, $agencyId);
    }

    /** an answer to a withdrawal request (accept / reject) settles the hold: it checks this before it writes anything */
    public static function canSettle(): bool
    {
        return FeatureCalls::has('host_agency_wallet.settle_reservation');
    }

    public static function reserve(int $agencyId, float|int|string $amount, string $note, int|string|null $relatedId = null): void
    {
        self::mustAnswer('host_agency_wallet.reserve');
        FeatureCalls::call('host_agency_wallet.reserve', null, $agencyId, $amount, $note, $relatedId);
    }

    public static function settleReservation(int $agencyId, float|int|string $amount, bool $approved, string $note, int|string|null $relatedId = null): void
    {
        self::mustAnswer('host_agency_wallet.settle_reservation');
        FeatureCalls::call('host_agency_wallet.settle_reservation', null, $agencyId, $amount, $approved, $note, $relatedId);
    }

    public static function adjustPaid(int $agencyId, float|int|string $amount, string $note, int|string|null $relatedId = null): void
    {
        self::mustAnswer('host_agency_wallet.adjust_paid');
        FeatureCalls::call('host_agency_wallet.adjust_paid', null, $agencyId, $amount, $note, $relatedId);
    }

    private static function mustAnswer(string $name): void
    {
        if (! FeatureCalls::has($name)) {
            throw new \RuntimeException("'{$name}' is not answered: the host agency wallet cannot be written, so the money step stops");
        }
    }
}
