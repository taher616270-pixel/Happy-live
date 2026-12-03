<?php

namespace Modules\Levels\Tests\Feature\Models;

use App\Models\User;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;
use Modules\Vip\Support\Privileges\PrivilegeReader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Services\EloquentLevelTierCatalog;
use Modules\Vip\Services\GatePrivilegeReader;
use Modules\Levels\Tests\Concerns\LevelTierCatalogContract;
use Tests\TestCase;

/** VIP answers the base's LevelTierCatalog and PrivilegeReader ports */
final class VipBasePortsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
    }

    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;
    use LevelTierCatalogContract;

    protected function catalogueWith(array $rows): LevelTierCatalog
    {
        // the ladder goes straight into the cache the catalogue reads: no rows written, so the contract may also hold a
        // tie on exp, which the table's UNIQUE (type, exp) key would refuse
        \Illuminate\Support\Facades\Cache::forever('level_tiers', collect(array_map(
            fn (LevelTierData $r) => (new LevelTier())->forceFill(['id' => $r->id, 'type' => $r->type, 'level' => $r->level, 'exp' => $r->exp, 'img' => $r->img, 'name' => $r->names['ar'] ?? ($r->names['en'] ?? null)]),
            $rows,
        )));
        $this->beforeApplicationDestroyed(fn () => LevelTier::flushLevelCaches());

        return new EloquentLevelTierCatalog();
    }

    public function test_vip_binds_the_real_ports(): void
    {
        $this->assertInstanceOf(EloquentLevelTierCatalog::class, app(LevelTierCatalog::class));
        $this->assertInstanceOf(GatePrivilegeReader::class, app(PrivilegeReader::class));
    }

    public function test_two_rows_for_one_level_answer_with_the_higher_exp(): void
    {
        // level_tiers has no unique key on (type, level); the setters used to read ORDER BY exp DESC LIMIT 1
        $c = $this->catalogueWith([new LevelTierData(1, 1, 2, 100), new LevelTierData(2, 1, 2, 250), new LevelTierData(3, 1, 2, 40)]);

        $this->assertEquals(250, $c->find(1, 2)?->exp);
    }

    public function test_privilege_reader_says_no_for_nobody_and_unknown_ids(): void
    {
        $r = new GatePrivilegeReader();
        $this->assertFalse($r->has(null, 1));
        $this->assertFalse($r->has(0, 1));
        $this->assertFalse($r->has(new User(), 1));
        $this->assertFalse($r->has('999999999', 1));
    }

}
