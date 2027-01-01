<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Admin\Support\RewardKinds;
use Modules\Mall\Models\PackageReward;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Services\VipPackageRewardKind;
use Tests\TestCase;

/**
 * K2 (the VIP side): a VIP level is a reward item of a super package because the VIP feature registers its kind and the `vip`
 * relation of a package reward row. Not flushed: this is what VipServiceProvider registered at boot. Red when the registration is
 * missing: the screen then offers no vip type and a stored vip row shows its raw target.
 */
final class VipPackageRewardKindTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_the_package_reward_row_reaches_its_vip_through_the_relation_the_feature_added',
    ];

    use DatabaseTransactions;

    private function ovip(string $name, string $img): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'level' => random_int(500, 600), 'name' => $name, 'price' => 1, 'expire' => 30, 'img' => $img, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_vip_feature_registers_its_kind_where_the_screen_had_it(): void
    {
        $kind = RewardKinds::find('vip');

        $this->assertInstanceOf(VipPackageRewardKind::class, $kind);
        $this->assertSame('target2', $kind->field(), 'the field posted under target2, as the screen always did');
        $this->assertSame(30, $kind->order(), 'after ware (10) and badge (20), before achievement (40): the order the type picker had');
        $this->assertSame(__('vip'), RewardKinds::options()['vip']);
    }

    public function test_labels_name_the_levels_that_exist_and_skip_the_ones_that_do_not(): void
    {
        $a = $this->ovip('k2-vip-a', 'ovip/a.png');
        $b = $this->ovip('k2-vip-b', 'ovip/b.png');

        $labels = RewardKinds::labels('vip', [$a, $b, 999999999]);

        $this->assertSame(['name' => 'k2-vip-a', 'image' => 'ovip/a.png', 'media' => 'ovip/a.png', 'badge' => 'ovip/a.png'], $labels[$a]);
        $this->assertSame(['name' => 'k2-vip-b', 'image' => 'ovip/b.png', 'media' => 'ovip/b.png', 'badge' => 'ovip/b.png'], $labels[$b]);
        $this->assertArrayNotHasKey(999999999, $labels);
        $this->assertSame([], RewardKinds::labels('vip', []));
    }

    public function test_the_package_reward_row_reaches_its_vip_through_the_relation_the_feature_added(): void
    {
        $id = $this->ovip('k2-vip-rel', 'ovip/rel.png');
        $row = new PackageReward(['type' => 'vip', 'target' => $id]);

        $this->assertTrue($row->isRelation('vip'));
        $this->assertSame($id, (int) $row->vip->id);
        $this->assertSame('k2-vip-rel', $row->vip->name);
        $this->assertFalse((new \ReflectionClass(PackageReward::class))->hasMethod('vip'), 'the model does not declare it any more');
    }

    public function test_the_option_list_of_the_field_is_the_levels_by_id_name(): void
    {
        $id = $this->ovip('k2-vip-opt', 'ovip/o.png');
        $form = new \Encore\Admin\Form(new PackageReward());

        (new VipPackageRewardKind())->addField($form);

        $field = collect($form->builder()->fields())->first(fn ($f) => $f->column() === 'target2');
        $this->assertNotNull($field, 'the picker is on the form under target2');
        $this->assertSame('k2-vip-opt', $this->optionsOf($field)[$id] ?? null);
    }

    private function optionsOf($field): array
    {
        $r = new \ReflectionProperty($field, 'options');
        $r->setAccessible(true);
        $o = $r->getValue($field);

        return $o instanceof \Closure ? $o() : (array) $o;
    }
}
