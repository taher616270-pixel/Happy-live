<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Marks ONE controller method whose route must answer even while the feature that owns it is switched off: the confirmation of a payment
 * company, or any other answer that finishes something a person already started and paid for.
 *
 *   #[AnswersWhenFeatureIsOff]
 *   public function webhook(Request $request) { ... }
 *
 * A route of a closed feature is a 404 (FeatureSwitchServiceProvider), so a person who paid just before the switch was closed would never get
 * what he paid for. The mark goes on the method and nowhere else: every other method of the same controller stays closed, the method that
 * STARTS something new above all. Only the 404 of the switch is lifted: the route's own middleware and the checks inside the method (the
 * signature of the company, the amount, the order) run as they always do. It is the same idea as RunsEvenWhenFeatureIsOff for a job.
 *
 * The base reads the mark and never names a feature. On a base that does not have this class the mark does nothing and breaks nothing.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class AnswersWhenFeatureIsOff
{
}
