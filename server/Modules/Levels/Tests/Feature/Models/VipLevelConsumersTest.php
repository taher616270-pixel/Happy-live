<?php

namespace Modules\Levels\Tests\Feature\Models;

use Modules\Levels\Admin\Support\CardLevelImages;
use Modules\Levels\Services\LevelNotifier;
use App\Http\Controllers\Api\V1\HomeController;
use App\Models\User;
use Modules\Levels\Services\ListLevelBadges;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;
use Modules\Levels\Services\NullLevelTierCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * Wave B (VIP): base consumers read the level ladders through LevelTierCatalog, never LevelTier. The seeded-ladder tests hold
 * values harvested from the parent commit (the table-reading code); the port tests fail on it.
 */
final class VipLevelConsumersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
        // the messages of the feature are templates of the base Notifier: no template, no message
        [$defs] = \App\Services\Notifications\NotificationTemplates::parseSlot(json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true)['slots']['notification_types'], 'levels');
        \App\Services\Notifications\NotificationTemplates::plant($defs, 'levels');
    }

    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private function ladders(): void
    {
        foreach ([1, 2, 3] as $type) {
            LevelTier::query()->where('type', $type)->delete();
            foreach ([[1, 10], [2, 100], [3, 1000]] as [$level, $exp]) {
                LevelTier::query()->create(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "t{$type}l{$level}.png", 'di' => 0, 'co' => 0]);
            }
        }
        LevelTier::flushLevelCaches();
        $this->beforeApplicationDestroyed(fn () => LevelTier::flushLevelCaches());
    }

    private function fake(): void
    {
        $this->app->instance(LevelTierCatalog::class, new class implements LevelTierCatalog {
            public function byType(int $type): array
            {
                return [new LevelTierData(7, $type, 4, 40, "port-t{$type}-l4.png"), new LevelTierData(8, $type, 5, 50, "port-t{$type}-l5.png")];
            }
            public function find(int $type, int $level): ?LevelTierData { return $level === 4 ? $this->byType($type)[0] : null; }
            public function nextAfter(int $type, int $level): ?LevelTierData { return $level < 5 ? $this->byType($type)[1] : null; }
            public function levelForExp(int $type, int|float $exp): ?LevelTierData { return null; }
        });
    }

    public function test_get_level_gives_img_and_level_of_the_asked_levels_only(): void
    {
        $this->ladders();
        $svc = app(ListLevelBadges::class);

        $rows = $svc->getLevel(collect([2, 3, 2, 99]), 2);

        $this->assertSame([['img' => 't2l2.png', 'level' => 2], ['img' => 't2l3.png', 'level' => 3]], $rows->map(fn ($r) => ['img' => $r->img, 'level' => $r->level])->sortBy('level')->values()->all());
        $this->assertSame('t1l1.png', $svc->getLevel(collect([1]))->where('level', 1)->first()->img);
        $this->assertCount(0, $svc->getLevel(collect([]), 1));
    }

    public function test_get_level_reads_the_port_and_a_base_without_levels_gives_nothing(): void
    {
        $this->fake();
        $this->assertSame('port-t1-l4.png', app(ListLevelBadges::class)->getLevel(collect([4]))->first()->img);

        $this->app->instance(LevelTierCatalog::class, new NullLevelTierCatalog());
        $this->assertCount(0, app(ListLevelBadges::class)->getLevel(collect([1, 2]), 2));
    }

    public function test_the_admin_presenter_level_image_reads_the_ladder(): void
    {
        $this->ladders();
        $m = new \ReflectionMethod(CardLevelImages::class, 'image');
        $m->setAccessible(true);
        $u = new User();
        $u->setRawAttributes(['sender_level' => 2, 'received_level' => 3], true);

        $this->assertSame('t2l2.png', $m->invoke(null, $u, 'senderLevelRel', 'sender_level', 2));
        $this->assertSame('t1l3.png', $m->invoke(null, $u, 'receiverLevelRel', 'received_level', 1));
        $this->assertSame('', $m->invoke(null, $u, 'x', 'nope', 1));
    }

    public function test_the_presenter_reads_the_port(): void
    {
        $this->fake();
        $m = new \ReflectionMethod(CardLevelImages::class, 'image');
        $m->setAccessible(true);
        $u = new User();
        $u->setRawAttributes(['sender_level' => 4], true);

        $this->assertSame('port-t2-l4.png', $m->invoke(null, $u, 'r', 'sender_level', 2));
    }

    public function test_user_level_details_remaining_comes_from_the_next_sender_step(): void
    {
        $this->ladders();
        $u = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 40]);
        $req = \Illuminate\Http\Request::create('/x', 'GET');
        $req->setUserResolver(fn () => $u);

        $data = app(\Modules\Levels\Http\Controllers\Api\UserLevelsController::class)->userLevelDetails($req)->getData(true)['data'];

        $this->assertSame('t2l1.png', $data['sender_img']);
        $this->assertEquals(60, $data['remaining_to_next_level'], 'the step above level 1 starts at 100, 40 earned');
    }

    public function test_the_level_up_messages_carry_the_picture_the_catalogue_gives_for_that_ladder_and_level(): void
    {
        $this->app->instance(\Modules\Levels\Contracts\LevelTierCatalog::class, new class implements \Modules\Levels\Contracts\LevelTierCatalog {
            public function byType(int $type): array { return []; }
            public function find(int $type, int $level): ?\Modules\Levels\Contracts\LevelTierData
            {
                return new \Modules\Levels\Contracts\LevelTierData(1, $type, $level, 0, "fake-t{$type}-l{$level}.png");
            }
            public function nextAfter(int $type, int $level): ?\Modules\Levels\Contracts\LevelTierData { return null; }
            public function levelForExp(int $type, int|float $exp): ?\Modules\Levels\Contracts\LevelTierData { return null; }
        });
        $u = User::factory()->create(['sender_level' => 6, 'received_level' => 9, 'is_logout' => 1]);

        (new LevelNotifier())->senderLevel($u->id);
        $this->assertSame(
            [rtrim(\getImagePath('fake-t2-l6.png'), '/')],
            \DB::table('official_messages')->where('user_id', $u->id)->pluck('img')->all(),
            'the sender message uses ladder 2 at the sender level (as a full URL)',
        );

        \DB::table('official_messages')->where('user_id', $u->id)->delete();
        (new LevelNotifier())->receiverLevel($u->id);
        $this->assertSame(
            [rtrim(\getImagePath('fake-t1-l9.png'), '/')],
            \DB::table('official_messages')->where('user_id', $u->id)->pluck('img')->all(),
            'the receiver message uses ladder 1 at the received level (as a full URL, like the sender one: the Notifier is the one sender)',
        );
    }

    public function test_these_base_files_no_longer_name_the_level_model(): void
    {
        foreach (['app/Helpers/CustomNotification.php', 'app/Http/Controllers/Api/V1/HomeController.php', 'app/Admin/Presenters/UserPresenter.php', 'Modules/Levels/Admin/Support/CardLevelImages.php', 'Modules/Levels/Services/LevelNotifier.php', 'Modules/Levels/Services/ListLevelBadges.php', 'Modules/Levels/Http/Controllers/Api/UserLevelsController.php'] as $f) {
            $this->assertStringNotContainsString('LevelTier::', (string) file_get_contents(base_path($f)), $f);
            $this->assertStringNotContainsString('Entities\LevelTier;', (string) file_get_contents(base_path($f)), $f);
        }
    }
}
