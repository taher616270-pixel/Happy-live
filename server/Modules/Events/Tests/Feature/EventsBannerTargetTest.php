<?php

namespace Modules\Events\Tests\Feature;

use App\Models\AppFeature;
use App\Support\BannerEventTargets;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The banner kinds this feature announces to the banners feature (BannerEventTargets): each one is offered on its surfaces, with a
 * translated name, exactly while the feature is on, and the banners feature knows none of them by name.
 */
class EventsBannerTargetTest extends TestCase
{
    use DatabaseTransactions;

    private const KINDS = [['event', 'banner_target_event', 'Events', ['carousel', 'splash']]];

    public function test_the_kinds_are_offered_with_their_translated_names_while_the_feature_is_on(): void
    {
        foreach (self::KINDS as [$kind, $label, $english, $surfaces]) {
            foreach ($surfaces as $surface) {
                $this->assertSame($label, BannerEventTargets::labelKeys($surface)[$kind] ?? null, "{$kind} on {$surface}");
            }
            $this->assertSame($english, __($label, [], 'en'), "{$kind}: the name is in this feature's translation");
            $this->assertNotSame($label, __($label, [], 'ar'), "{$kind}: and in Arabic");
        }
    }

    public function test_the_kinds_disappear_when_the_feature_is_switched_off(): void
    {
        AppFeature::updateOrCreate(['slug' => 'events'], ['name' => 'events', 'status' => 0]);
        Cache::forget('app_feature_status_events');
        FeatureSwitch::flush();

        try {
            foreach (self::KINDS as [$kind, , , $surfaces]) {
                foreach ($surfaces as $surface) {
                    $this->assertArrayNotHasKey($kind, BannerEventTargets::labelKeys($surface), "{$kind} is gone with the feature");
                }
            }
        } finally {
            Cache::forget('app_feature_status_events');
            FeatureSwitch::flush();
        }
    }
}
