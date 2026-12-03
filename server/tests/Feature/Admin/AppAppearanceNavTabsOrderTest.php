<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\AppAppearanceOptions;
use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/**
 * Two screens that sit in the same bottom-bar slot: the App Appearance page names the slot after the one with the smaller `order`,
 * whichever of them registered first (the modules load in no promised order).
 */
class AppAppearanceNavTabsOrderTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (['qa_nav_late', 'qa_nav_early'] as $key) {
            PanelSlots::forget('default_screen.option', $key);
        }
        parent::tearDown();
    }

    private function register(string $key, int $order): void
    {
        PanelSlots::register('default_screen.option', $key, $key, ['label' => "Label {$key}", 'nav_label' => "Label {$key}", 'enabled' => fn () => true, 'nav_tab' => 1, 'order' => $order]);
    }

    public function test_the_smaller_order_names_the_slot_when_it_registered_last(): void
    {
        $this->register('qa_nav_late', -10);
        $this->register('qa_nav_early', -20);

        $this->assertSame('Label qa_nav_early', AppAppearanceOptions::navTabs()[1]);
    }

    public function test_the_smaller_order_names_the_slot_when_it_registered_first(): void
    {
        $this->register('qa_nav_early', -20);
        $this->register('qa_nav_late', -10);

        $this->assertSame('Label qa_nav_early', AppAppearanceOptions::navTabs()[1]);
    }
}
