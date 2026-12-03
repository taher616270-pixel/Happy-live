<?php

declare(strict_types=1);

namespace Modules\Banners\Tests;

use App\Support\BannerEventTargets;
use App\Support\StripPlaces;

/**
 * The places of a banner are the list pages the installed features announce: a test of the panel forms or of the API announces two of its
 * own (the first is where a country manager's banners show) and puts back what was announced. The method names are the old ones, kept so the tests
 * that use the trait did not change. The kinds of event a banner can open are announced the same way: a test starts with none and puts back what was announced.
 */
trait OpensTheHomeTabs
{
    private array $placesBefore = [];

    private array $eventKindsBefore = [];

    private function openTheHomeTabs(): void
    {
        $this->placesBefore = (new \ReflectionProperty(StripPlaces::class, 'places'))->getValue();
        StripPlaces::flush();
        $this->eventKindsBefore = (new \ReflectionProperty(BannerEventTargets::class, 'targets'))->getValue();
        BannerEventTargets::flush();
        StripPlaces::announce('qa_strip_a', 'qa', 'QA strip A', country: true);
        StripPlaces::announce('qa_strip_b', 'qa', 'QA strip B');
    }

    private function restoreTheHomeTabs(): void
    {
        (new \ReflectionProperty(StripPlaces::class, 'places'))->setValue(null, $this->placesBefore);
        (new \ReflectionProperty(BannerEventTargets::class, 'targets'))->setValue(null, $this->eventKindsBefore);
    }
}
