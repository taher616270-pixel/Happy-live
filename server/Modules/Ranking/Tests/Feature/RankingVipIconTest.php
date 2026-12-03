<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Laravel\Sanctum\Sanctum;
use Modules\Ranking\Services\RankingService;
use Modules\Ranking\Tests\Support\CallsTheRankingApi;
use ReflectionMethod;
use ReflectionProperty;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The VIP plate of a ranking row is the icon the user wears, with the shape of its picture (`vip_level_img` and `vip_aspect`, as the
 * identity row of `GET vip/identity` has them), read from the store's `mall.vip_icons_media` for the ids of the page in one call.
 * The store here is a stand-in that records what it was asked.
 */
final class RankingVipIconTest extends RegressionTestCase
{
    use CallsTheRankingApi;

    /** @var array<int, array{img: string, anim: string, anim_type: string, aspect: ?float}> */
    private array $worn = [];

    /** @var list<list<int>> the ids of every ask */
    private array $asked = [];

    private mixed $original = null;

    protected function setUp(): void
    {
        parent::setUp();
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $this->original = $calls->getValue()['mall.vip_icons_media'] ?? null;
        FeatureCalls::register('mall.vip_icons_media', 'mall', function (array $ids): array {
            $this->asked[] = array_values($ids);

            return array_intersect_key($this->worn, array_flip($ids));
        });
    }

    protected function tearDown(): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        if ($this->original !== null) {
            $all['mall.vip_icons_media'] = $this->original;
        } else {
            unset($all['mall.vip_icons_media']);
        }
        $calls->setValue(null, $all);
        parent::tearDown();
    }

    private function wears(User $user, string $img, ?float $aspect): void
    {
        $this->worn[$user->id] = ['img' => $img, 'anim' => '', 'anim_type' => '', 'aspect' => $aspect];
    }

    private function board(array $users, ?User $me = null): array
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($me ?? $this->makeUser());
        $scores = [];
        foreach ($users as $i => $u) {
            $scores[$u->id] = 1000 - $i;
        }
        $this->boardOf($scores);
        $this->asked = [];

        $response = $this->postJson($this->rankingUrl(), ['class' => 1, 'type' => 0, 'is_home' => 0])->assertOk();
        $this->assertTrue((bool) $response->json('success'));

        return $response->json('data');
    }

    private function rowOf(array $data, User $user): array
    {
        foreach (array_merge($data['top'], $data['other']) as $row) {
            if ((int) ($row['user_id'] ?? 0) === $user->id) {
                return $row;
            }
        }
        $this->fail("user {$user->id} is not on the board");
    }

    public function test_a_row_carries_the_worn_icon_and_its_shape_and_who_wears_none_has_empty_values(): void
    {
        [$wide, $square, $unknown, $none] = [$this->makeUser(), $this->makeUser(), $this->makeUser(), $this->makeUser()];
        $this->wears($wide, 'icons/wide.png', 4.0);
        $this->wears($square, 'icons/square.png', 1.0);
        $this->wears($unknown, 'icons/unreadable.png', null);

        $data = $this->board([$wide, $square, $unknown, $none]);

        $this->assertSame(['icons/wide.png', 4.0], [$this->rowOf($data, $wide)['vip_level_img'], (float) $this->rowOf($data, $wide)['vip_aspect']]);
        $this->assertSame(['icons/square.png', 1.0], [$this->rowOf($data, $square)['vip_level_img'], (float) $this->rowOf($data, $square)['vip_aspect']]);
        $this->assertSame('icons/unreadable.png', $this->rowOf($data, $unknown)['vip_level_img']);
        $this->assertNull($this->rowOf($data, $unknown)['vip_aspect']);
        $this->assertSame('', $this->rowOf($data, $none)['vip_level_img']);
        $this->assertNull($this->rowOf($data, $none)['vip_aspect']);
        $this->assertArrayHasKey('vip_aspect', $this->rowOf($data, $none), 'the key is always there, like the identity row\'s');
    }

    public function test_the_own_card_carries_it_too_and_the_empty_places_have_the_key(): void
    {
        $me = $this->makeUser();
        $other = $this->makeUser();
        $this->wears($me, 'icons/me.png', 3.5);

        $data = $this->board([$other], $me);

        $this->assertSame('icons/me.png', $data['user']['vip_level_img']);
        $this->assertSame(3.5, $data['user']['vip_aspect']);
        $this->assertArrayHasKey('vip_aspect', $data['top'][2], 'a place nobody holds has the key too');
        $this->assertNull($data['top'][2]['vip_aspect']);
    }

    public function test_the_rows_of_a_page_are_asked_in_one_call_and_the_own_card_in_one_more(): void
    {
        $users = [];
        for ($i = 0; $i < 10; $i++) {
            $users[] = $this->makeUser();
            $this->wears($users[$i], "icons/{$i}.png", 2.0);
        }

        $this->board($users);
        $ten = count($this->asked);
        $this->assertSame(2, $ten, 'the page of the rows, and the own card');
        $this->assertCount(10, $this->asked[0], 'one call carries the ids of the whole page');

        $this->board([$users[0]]);
        $this->assertSame($ten, count($this->asked), 'the same number of asks for one row as for ten');
    }

    public function test_thirty_ids_are_one_ask_and_a_hundred_are_two_never_one_per_row(): void
    {
        $ids = range(1, 100);
        $this->asked = [];
        $read = new ReflectionMethod(RankingService::class, 'vipIcons');
        $read->setAccessible(true);
        $service = app(RankingService::class);
        $this->worn[7] = ['img' => 'icons/7.png', 'anim' => '', 'anim_type' => '', 'aspect' => 2.0];

        $read->invoke($service, array_slice($ids, 0, 30));
        $this->assertCount(1, $this->asked);

        $this->asked = [];
        $out = $read->invoke($service, $ids);
        $this->assertCount(2, $this->asked);
        $this->assertSame([7 => ['img' => 'icons/7.png', 'aspect' => 2.0]], $out);

        $this->asked = [];
        $this->assertSame([], $read->invoke($service, []));
        $this->assertSame([], $this->asked, 'no ids, no call');
    }

    public function test_a_server_without_the_store_still_answers_and_the_rows_have_empty_values(): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        unset($all['mall.vip_icons_media']);
        $calls->setValue(null, $all);
        $a = $this->makeUser();

        $data = $this->board([$a]);

        $this->assertSame('', $this->rowOf($data, $a)['vip_level_img']);
        $this->assertNull($this->rowOf($data, $a)['vip_aspect']);
    }
}
