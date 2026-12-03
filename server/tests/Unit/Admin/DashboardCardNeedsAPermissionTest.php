<?php

namespace Tests\Unit\Admin;

use App\Admin\Support\PanelSlots;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * A dashboard data endpoint registered without a permission would open to everyone who can reach the panel (AllStatisticController lets a card with no permission through unchecked). So registering one is refused.
 */
class DashboardCardNeedsAPermissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PanelSlots::flush();
    }

    protected function tearDown(): void
    {
        PanelSlots::flush();
        parent::tearDown();
    }

    public function test_a_card_without_a_permission_is_refused_whatever_the_way_it_is_missing(): void
    {
        foreach ([[], ['permission' => ''], ['permission' => '  '], ['permission' => null], ['permission' => ['browse-dashboard']]] as $i => $extra) {
            try {
                PanelSlots::register('dashboard.card', 'card' . $i, 'x', ['uri' => 'statistics/x', 'handler' => fn () => null] + $extra);
                $this->fail('case ' . $i . ' was accepted');
            } catch (InvalidArgumentException) {
                $this->assertNull(PanelSlots::get('dashboard.card', 'card' . $i));
            }
        }
    }

}
