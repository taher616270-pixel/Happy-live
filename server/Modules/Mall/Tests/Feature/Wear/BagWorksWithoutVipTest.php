<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Console\WearReconcile;
use Modules\Mall\Models\Pack;
use Modules\Mall\Services\Wear\PackEligibility;
use Tests\TestCase;

/**
 * The bag is installed without the VIP feature: "which VIPs are on" is the VIP's answer (FeatureCalls vip.*), never a read of its
 * table. With the answer missing there is no VIP that is on, so a pack that came with a VIP holds nothing, and the sweep still runs.
 */
class BagWorksWithoutVipTest extends TestCase
{
    use DatabaseTransactions;

    private array $removed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        foreach (array_keys($all) as $name) {
            if (str_starts_with($name, 'vip.')) {
                $this->removed[$name] = $all[$name];
                unset($all[$name]);
            }
        }
        $calls->setValue(null, $all);
    }

    protected function tearDown(): void
    {
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls->setValue(null, $calls->getValue() + $this->removed);
        parent::tearDown();
    }

    private function queriesTouchingVipTable(callable $run): array
    {
        $seen = [];
        DB::listen(function ($q) use (&$seen) {
            if (str_contains($q->sql, 'users_vips')) {
                $seen[] = $q->sql;
            }
        });
        $run();

        return $seen;
    }

    public function test_the_valid_vips_are_none_and_the_table_is_not_read(): void
    {
        $this->assertFalse(FeatureCalls::has('vip.valid_ids'));

        $seen = $this->queriesTouchingVipTable(function () use (&$one, &$many) {
            $one = PackEligibility::validVips(1);
            $many = PackEligibility::validVipsForUsers([1, 2]);
        });

        $this->assertSame([], $one);
        $this->assertSame([], $many);
        $this->assertSame([], $seen);
    }

    public function test_a_pack_that_came_with_a_vip_holds_nothing_and_a_plain_pack_still_does(): void
    {
        $withVip = new Pack(['user_id' => 1, 'expire' => 0, 'vip_user_id' => 5]);
        $plain = new Pack(['user_id' => 1, 'expire' => 0]);

        $seen = $this->queriesTouchingVipTable(function () use ($withVip, $plain, &$a, &$b) {
            $a = PackEligibility::holdsItem($withVip, false);
            $b = PackEligibility::holdsItem($plain, false);
        });

        $this->assertFalse($a);
        $this->assertTrue($b);
        $this->assertSame([], $seen);
    }

    public function test_the_expired_sweep_asks_the_vip_feature_not_its_table(): void
    {
        $candidates = new \ReflectionMethod(WearReconcile::class, 'candidates');
        $sql = '';
        foreach ([4, 12] as $type) {
            $sql .= $candidates->invoke(new WearReconcile(), $type, $type === 12 ? null : 'dress_1', true)->toSql();
        }

        $this->assertStringContainsString('packs', $sql);
        $this->assertStringNotContainsString('users_vips', $sql);
    }
}
