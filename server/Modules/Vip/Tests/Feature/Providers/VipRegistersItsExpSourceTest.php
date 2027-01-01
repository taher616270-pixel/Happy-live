<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Providers;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/** The exp a VIP purchase earns is this feature's own entry in the levels place: the levels feature reads it, the VIP names no levels class. */
final class VipRegistersItsExpSourceTest extends TestCase
{
    public function test_the_purchase_source_is_in_the_levels_exp_sources_place(): void
    {
        $source = PanelSlots::get('levels.exp_sources', 'vip.purchase');

        $this->assertNotNull($source);
        $this->assertSame('wealth', $source['ladder']);
        $this->assertSame(1.0, $source['multiplier']);
        $this->assertNull($source['fixed_amount']);
        $this->assertNotSame($source['name'], __($source['name']), 'the source name is a translation key that resolves');
    }

}
