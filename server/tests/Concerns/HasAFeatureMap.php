<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Support\Account\AccountForfeiters;
use App\Support\FeatureSwitch;

/**
 * A test of the base that registers a settler (or any entry) for a feature of its own invention needs a feature map that is not empty: with no
 * feature on disk (the base the buyer gets) AccountForfeiters refuses every register(), by design. This gives the test a map with one stand-in
 * feature when the real one is empty, and puts the real one back when the test ends. With features installed the real map is left alone.
 */
trait HasAFeatureMap
{
    protected function useAStandInFeatureMapWhenTheRealOneIsEmpty(): void
    {
        if (FeatureSwitch::manifests() !== []) {
            return;
        }
        FeatureSwitch::useManifests(fn () => ['qa_stand_in' => ['slug' => 'qa_stand_in', 'module' => 'QaStandIn', 'app_switch' => 'qa_stand_in']]);
        $this->beforeApplicationDestroyed(fn () => FeatureSwitch::useManifests(null));
    }

    /**
     * The settlers the installed features declare (agencies, bd: account_settlers) would make the registry refuse a delete for want of their real
     * settlers, installed here or not: a test that brings its own settlers declares none of them.
     */
    protected function declareNoSettlersOfTheInstalledFeatures(): void
    {
        AccountForfeiters::declaredBy(fn () => []);
        $this->beforeApplicationDestroyed(fn () => AccountForfeiters::declaredBy(null));
    }
}
