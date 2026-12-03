<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Tests\TestCase;

/**
 * A person of the following / followers / friends / visitors lists carries the VIP icon he wears and the shape of its picture
 * (`vip.vip_img` and `vip.vip_aspect`, as `GET vip/identity` has them) so the app draws the badge in its own shape and never stretched.
 * The store answers `mall.vip_icons_media`; here it is a stand-in that records what it was asked: the whole page is ONE ask, whatever its length.
 */
#[Group('needs:Levels')]
final class PeopleListsCarryTheVipIconShapeTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    /** @var array<int, array{img: string, anim: string, anim_type: string, aspect: ?float}> */
    private array $worn = [];

    /** @var list<list<int>> */
    private array $asked = [];

    private mixed $original = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Levels');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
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

    private function follow(User $from, User $to): void
    {
        DB::table('follows')->insert(['user_id' => $from->id, 'followed_user_id' => $to->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<int, array> the rows of a list by user id */
    private function rows(string $url): array
    {
        $this->asked = [];
        $data = $this->getJson($url)->assertOk()->json('data');
        $data = $data['data'] ?? $data;

        return array_column($data, null, 'id');
    }

    public function test_following_followers_and_visitors_carry_the_icon_and_its_shape(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $wide = User::factory()->create(['is_logout' => 0]);
        $plain = User::factory()->create(['is_logout' => 0]);
        $this->wears($wide, 'icons/wide.png', 4.0);
        foreach ([$wide, $plain] as $other) {
            $this->follow($me, $other);
            $this->follow($other, $me);
            DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $other->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        Sanctum::actingAs($me);

        foreach (['/api/relations?type=1', '/api/relations?type=2', '/api/profile/visitors'] as $url) {
            $rows = $this->rows($url);
            $this->assertSame('icons/wide.png', $rows[$wide->id]['vip']['vip_img'], $url);
            $this->assertSame(4.0, (float) $rows[$wide->id]['vip']['vip_aspect'], $url);
            $this->assertSame('', $rows[$plain->id]['vip']['vip_img'], $url);
            $this->assertNull($rows[$plain->id]['vip']['vip_aspect'], $url);
            $this->assertArrayHasKey('img', $rows[$wide->id]['vip'], 'the old key stays: ' . $url);
        }
    }

    public function test_a_server_without_the_store_sends_neither_key(): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        unset($all['mall.vip_icons_media']);
        $calls->setValue(null, $all);
        $this->assertFalse(FeatureCalls::has('mall.vip_icons_media'));

        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0]);
        $this->follow($me, $other);
        Sanctum::actingAs($me);

        $row = $this->rows('/api/relations?type=1')[$other->id];
        $this->assertArrayNotHasKey('vip_img', $row['vip']);
        $this->assertArrayNotHasKey('vip_aspect', $row['vip']);
        $this->assertSame([], $this->asked);
    }

    /** @return array<string, array{0: string}> */
    public static function lists(): array
    {
        return [
            'following' => ['following'],
            'followers' => ['followers'],
            'friends' => ['friends'],
            'visitors' => ['visitors'],
            'following of another person' => ['following_of'],
        ];
    }

    /** the list and the people on it: [url, [users]] */
    private function listWith(string $list, User $me, int $n): array
    {
        $other = User::factory()->create(['is_logout' => 0]);
        $people = [];
        for ($i = 0; $i < $n; $i++) {
            $people[$i] = User::factory()->create(['is_logout' => 0]);
            $this->wears($people[$i], "icons/$i.png", 2.0);
            match ($list) {
                'following' => $this->follow($me, $people[$i]),
                'followers' => $this->follow($people[$i], $me),
                'friends' => DB::table('f_profile__friendships')->insert(['user_a_id' => min($me->id, $people[$i]->id), 'user_b_id' => max($me->id, $people[$i]->id), 'created_at' => now(), 'updated_at' => now()]),
                'visitors' => DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $people[$i]->id, 'created_at' => now(), 'updated_at' => now()]),
                'following_of' => $this->follow($other, $people[$i]),
            };
        }
        $url = match ($list) {
            'following' => '/api/relations?type=1',
            'followers' => '/api/relations?type=2',
            'friends' => '/api/relations?type=3',
            'visitors' => '/api/profile/visitors',
            'following_of' => '/api/relations?type=1&user_id=' . $other->id,
        };

        return [$url, $people];
    }

    #[DataProvider('lists')]
    public function test_each_list_is_one_ask_of_the_store_for_2_people_and_for_8(string $list): void
    {
        foreach ([2, 8] as $n) {
            $me = User::factory()->create(['is_logout' => 0]);
            Sanctum::actingAs($me);
            [$url, $people] = $this->listWith($list, $me, $n);

            $rows = $this->rows($url);

            $this->assertCount($n, $rows, "$list: $n people on the page");
            $this->assertCount(1, $this->asked, "$list: one ask of the store for $n people");
            $this->assertEqualsCanonicalizing(array_map(fn (User $u) => $u->id, $people), $this->asked[0], $list);
            foreach ($people as $i => $person) {
                $this->assertSame("icons/$i.png", $rows[$person->id]['vip']['vip_img'], $list);
            }
        }
    }
}
