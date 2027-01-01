<?php

namespace Modules\Vip\Tests\Feature\Privileges;

use Modules\Vip\Admin\Selectables\Privileges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #735 (owner decision 2026-10-08): a privilege kind nobody registers (type 99 here) is offered nowhere in the panel.
 * The list screen, the product-link form and the API are pinned by PrivilegeGateTest; this pins the level form's picker and
 * the level grid's "setting" link, which used to read every privilege of the level.
 */
class AnonymousEntryHiddenInPanelTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use DatabaseTransactions;

    public function test_the_level_form_picker_does_not_list_a_kind_nobody_registers_but_lists_the_others(): void
    {
        \App\Admin\Support\PanelSlots::forget(\Modules\Vip\Support\Privileges\PrivilegeKinds::PLACE, '99');   // nobody registers it
        $ids = [];
        foreach ([99, 18] as $type) {
            $ids[$type] = (int) DB::table('vip_privileges')->insertGetId([
                'name' => "QA-735-hide-{$type}", 'title' => 't', 'type' => $type,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $picker = new Privileges(true);
        $picker->make();
        $listed = collect($picker->model()->buildData(false))->pluck('id')->map(fn ($i) => (int) $i)->all();

        $this->assertNotContains($ids[99], $listed);
        $this->assertContains($ids[18], $listed);
    }

    public function test_a_level_linked_to_a_kind_nobody_registers_does_not_carry_it(): void
    {
        \App\Admin\Support\PanelSlots::forget(\Modules\Vip\Support\Privileges\PrivilegeKinds::PLACE, '99');
        $vip = (int) DB::table('o_vips')->insertGetId(['level' => random_int(500, 900), 'name' => 'qa-735', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $unregistered = (int) DB::table('vip_privileges')->insertGetId(['name' => 'QA-735-99', 'type' => 99, 'created_at' => now(), 'updated_at' => now()]);
        $coloured = (int) DB::table('vip_privileges')->insertGetId(['name' => 'QA-735-18', 'type' => 18, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vip_prev')->insert([['o_vip_id' => $vip, 'o_vip_privilege_id' => $unregistered], ['o_vip_id' => $vip, 'o_vip_privilege_id' => $coloured]]);

        $this->assertSame([18], \Modules\Vip\Entities\OVip::findOrFail($vip)->privilegs->pluck('type')->map(fn ($t) => (int) $t)->all());
    }
}
