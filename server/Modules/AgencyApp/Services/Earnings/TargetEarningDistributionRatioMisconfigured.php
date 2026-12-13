<?php

namespace Modules\AgencyApp\Services\Earnings;

use DomainException;

/**
 * RegularTarget::resolveWeights() refuses to price anyone while the Salary
 * Distribution Ratio settings (diamonds+hours+days) do not sum to 100 - a
 * real admin misconfiguration, not a per-host failure (adversarial review
 * 2026-09-23).
 *
 * A DEDICATED CLASS, not a bare \DomainException: TargetGeneration::booted()
 * and UnitTargetPolicy's own immutability guards throw plain \DomainException
 * for an entirely different reason (an insert-only row being changed), and a
 * catch(\DomainException) around HostEarningsService::calculateTarget()'s
 * call graph would surface either one to a host as "the salary ratio is
 * wrong" - the wrong diagnosis for a problem that has nothing to do with the
 * ratio. Catching this class specifically means a caller only ever sees this
 * message for the one condition it actually describes.
 */
final class TargetEarningDistributionRatioMisconfigured extends DomainException
{
}
