<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Marks a job (or a queued listener, mailable, notification, broadcast) that must run even while the feature that owns it is switched off.
 * The switch stops a feature from STARTING new things; a job that finishes something already started (closes a round, returns coins that were
 * taken, releases a hold) must not be dropped by it, or the thing stays open for ever. FeatureJobPipe and FeatureAwareDispatcher run an
 * implementer whatever the switch says. The base asks only for this interface: it never names a feature or a job.
 */
interface RunsEvenWhenFeatureIsOff
{
}
