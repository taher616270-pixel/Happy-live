<?php

namespace Modules\Levels\Tests\Feature\Models;

use Modules\Vip\Contracts\VipCatalog;
use App\Models\User;
use Modules\Vip\Support\NullPorts\NullVipCatalog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Services\EloquentVipCatalog;
use Tests\TestCase;

/**
 * W5-3: User.php no longer declares the VIP / level relations; the VIP provider registers them under the same names.
 * Modules/Levels/Tests/Fixtures/vip-user-relations.json holds the query each one built while User still declared it (dumped from the
 * parent commit), so a registration that drifts from the original - or goes missing - fails here.
 */
final class VipUserRelationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
    }

    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(): User
    {
        $u = new User();
        $u->setRawAttributes(['id' => 7, 'sender_level' => 3, 'received_level' => 4, 'total_sender_level' => 5, 'total_received_level' => 6, 'charge_level' => 2], true);

        return $u;
    }

    public function test_user_does_not_declare_the_vip_relations_any_more(): void
    {
        foreach ([...array_keys($this->golden()), 'getImageReceiverOrSender'] as $name) {
            $this->assertFalse((new \ReflectionClass(User::class))->hasMethod($name), "{$name} is declared on User again");
        }
    }

    public function test_every_relation_builds_exactly_the_query_it_built_when_user_declared_it(): void
    {
        Carbon::setTestNow('2030-01-01 00:00:00');
        $u = $this->user();

        foreach ($this->golden() as $name => $want) {
            $relation = $u->{$name}();
            if ($name === 'chargeLevel' && ! (\Nwidart\Modules\Facades\Module::has('LevelsCharge') && \Nwidart\Modules\Facades\Module::isEnabled('LevelsCharge'))) {
                // the charge ladder is the LevelsCharge feature's relation (it registers it); without that feature the user answers the closed relation
                $this->assertSame('NullRelation', class_basename($relation), $name);
                continue;
            }
            $this->assertSame($want['class'], class_basename($relation), $name);
            $this->assertSame($want['sql'], $relation->toSql(), $name);
            $this->assertEquals($want['bindings'], $relation->getBindings(), $name);
            $this->assertSame($want['eager'], array_keys($relation->getEagerLoads()), $name);
        }
    }

    public function test_the_tier_image_method_still_answers_through_the_extension(): void
    {
        $u = $this->user();
        $this->assertSame('levels', \App\Support\UserExtensions::registered()['methods']['getImageReceiverOrSender'] ?? null);
        $this->assertNull($u->getImageReceiverOrSender('x', 99), 'a ladder that does not exist answers null, as before');
    }

    public function test_the_vip_catalog_is_the_real_one_and_reads_ovip_rows(): void
    {
        $this->assertInstanceOf(EloquentVipCatalog::class, app(VipCatalog::class));

        $a = OVip::create(['name' => 'QA-W53-A', 'level' => 901, 'price' => 1, 'expire' => 30, 'img' => 'a.png']);
        $b = OVip::create(['name' => 'QA-W53-B', 'level' => 902, 'price' => 1, 'expire' => 30, 'img' => 'b.png']);
        $c = app(VipCatalog::class);

        $this->assertSame(['id' => $a->id, 'name' => 'QA-W53-A', 'level' => 901], $c->find($a->id));
        $this->assertNull($c->find(999999999));
        $this->assertSame([$b->id => ['id' => $b->id, 'name' => 'QA-W53-B', 'level' => 902]], $c->byIds([$b->id, 999999999, 0, -1]));
        $this->assertSame([], $c->byIds([]));
        $this->assertSame(901, $c->idsByLevel()[$a->id]);
        $this->assertContains($b->id, array_column($c->all(), 'id'));
    }

    public function test_without_the_feature_the_null_catalog_answers_nothing(): void
    {
        $this->app->bind(VipCatalog::class, NullVipCatalog::class);
        $c = app(VipCatalog::class);

        $this->assertSame([], $c->all());
        $this->assertNull($c->find(1));
        $this->assertSame([], $c->byIds([1]));
        $this->assertSame([], $c->idsByLevel());
    }

    /** @return array<string,array{class:string,sql:string,bindings:list<mixed>,eager:list<string>}> */
    private function golden(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../Fixtures/vip-user-relations.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
