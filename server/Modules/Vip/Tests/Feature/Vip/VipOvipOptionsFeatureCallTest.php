<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Admin\Support\PanelSlots;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Tests\TestCase;

/**
 * The VIP-level options of the panel filters (Common::by_ovip_filter) come from the VIP feature through FeatureCalls
 * 'vip.ovip_options': the real provider's closure, over real o_vips rows, against the loop the base used to run. The registry is
 * deliberately NOT flushed: what is under test is what VipServiceProvider registered at boot.
 */
final class VipOvipOptionsFeatureCallTest extends TestCase
{
    use DatabaseTransactions;

    /** the base's body before it moved (the old FilterTrait::by_ovip_filter), word for word */
    private function oldFilter(): array
    {
        $ops = [0 => 'no ovip'];
        $OVips = OVip::query()->get();
        foreach ($OVips as $OVips) {
            $ops[$OVips->id] = $OVips->level;
        }

        return $ops;
    }

    private function ovip(int $level, string $name): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => $name, 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_registered_options_are_the_old_filter_over_real_rows(): void
    {
        $a = $this->ovip(701, 'u2-a');
        $b = $this->ovip(703, 'u2-b');
        $c = $this->ovip(702, 'u2-c');

        $now = (PanelSlots::get('users.filter', 'vip')['options'])();

        $this->assertSame($this->oldFilter(), $now, 'same keys, same values, same order as the loop it replaced');
        $this->assertSame(701, $now[$a]);
        $this->assertSame(703, $now[$b]);
        $this->assertSame(702, $now[$c]);
        $this->assertSame('no ovip', $now[0]);
        $this->assertTrue(FeatureCalls::has('vip.ovip_options'), 'registered by the VIP provider at boot');
    }

    public function test_the_levels_are_what_is_listed_not_the_names(): void
    {
        $id = $this->ovip(777, 'u2-name-not-level');

        $this->assertSame(777, (PanelSlots::get('users.filter', 'vip')['options'])()[$id]);
    }

}
