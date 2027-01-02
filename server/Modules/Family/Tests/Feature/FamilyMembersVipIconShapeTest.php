<?php

namespace Modules\Family\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use ReflectionProperty;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * A member row carries the VIP icon the user wears and the shape of its picture (`vip_level_img` and `vip_aspect`, as the ranking rows and
 * `GET vip/identity` have them) so the app draws the badge in its own shape and never stretched. The store answers `mall.vip_icons_media`;
 * here it is a stand-in that records what it was asked: the whole page (admins, members) is one ask.
 */
class FamilyMembersVipIconShapeTest extends TestCase
{
    use AppliesPanelBans;
    use BaseFactoryColumns;
    use DatabaseTransactions;

    /** @var array<int, array{img: string, anim: string, anim_type: string, aspect: ?float}> */
    private array $worn = [];

    /** @var list<list<int>> */
    private array $asked = [];

    private mixed $original = null;

    private Family $family;

    /** @var array<string, User> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        User::$withoutAppends = false;
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);

        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $this->original = $calls->getValue()['mall.vip_icons_media'] ?? null;
        FeatureCalls::register('mall.vip_icons_media', 'mall', function (array $ids): array {
            $this->asked[] = array_values($ids);

            return array_intersect_key($this->worn, array_flip($ids));
        });

        foreach (['owner' => 2, 'admin' => 1, 'wide' => 0, 'square' => 0, 'unreadable' => 0, 'none' => 0] as $name => $type) {
            $this->people[$name] = $this->appUser();
        }
        $this->family = Family::query()->create(['name' => 'vip-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->people['owner']->id, 'num' => 20, 'image' => '']);
        foreach ($this->people as $name => $user) {
            $type = ['owner' => 2, 'admin' => 1][$name] ?? 0;
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }
        $this->wears('owner', 'icons/owner.png', 2.0);
        $this->wears('wide', 'icons/wide.png', 4.0);
        $this->wears('square', 'icons/square.png', 1.0);
        $this->wears('unreadable', 'icons/unreadable.png', null);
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

    private function wears(string $name, string $img, ?float $aspect): void
    {
        $this->worn[$this->people[$name]->id] = ['img' => $img, 'anim' => '', 'anim_type' => '', 'aspect' => $aspect];
    }

    /** @return array<int, array> every row of the answer by user id */
    private function rows(): array
    {
        Sanctum::actingAs($this->people['wide']->fresh());
        $this->asked = [];
        $data = $this->postJson('/api/families/getMembersList', ['family_id' => $this->family->id])->assertOk()->json('data');
        $rows = [$data['owner']['id'] => $data['owner']];
        foreach (array_merge($data['admins'], $data['members']) as $row) {
            $rows[$row['id']] = $row;
        }

        return $rows;
    }

    private function row(array $rows, string $name): array
    {
        return $rows[$this->people[$name]->id];
    }

    public function test_every_row_carries_the_worn_icon_and_its_shape_and_who_wears_none_has_empty_values(): void
    {
        $rows = $this->rows();

        $this->assertSame(['icons/owner.png', 2.0], [$this->row($rows, 'owner')['vip_level_img'], (float) $this->row($rows, 'owner')['vip_aspect']]);
        $this->assertSame(['icons/wide.png', 4.0], [$this->row($rows, 'wide')['vip_level_img'], (float) $this->row($rows, 'wide')['vip_aspect']]);
        $this->assertSame(['icons/square.png', 1.0], [$this->row($rows, 'square')['vip_level_img'], (float) $this->row($rows, 'square')['vip_aspect']]);
        $this->assertSame('icons/unreadable.png', $this->row($rows, 'unreadable')['vip_level_img']);
        $this->assertNull($this->row($rows, 'unreadable')['vip_aspect']);
        $this->assertSame('', $this->row($rows, 'none')['vip_level_img']);
        $this->assertArrayHasKey('vip_aspect', $this->row($rows, 'none'), 'the key is always there when the store is');
        $this->assertNull($this->row($rows, 'none')['vip_aspect']);
        $this->assertSame('', $this->row($rows, 'admin')['vip_level_img'], 'an admin with no icon is empty too');
    }

    public function test_a_server_without_the_store_sends_neither_key(): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        unset($all['mall.vip_icons_media']);
        $calls->setValue(null, $all);
        $this->assertFalse(FeatureCalls::has('mall.vip_icons_media'));

        foreach ($this->rows() as $row) {
            $this->assertArrayNotHasKey('vip_level_img', $row);
            $this->assertArrayNotHasKey('vip_aspect', $row);
        }
        $this->assertSame([], $this->asked);
    }

    public function test_the_whole_page_is_one_ask_of_the_store_whatever_its_length(): void
    {
        $this->rows();

        $this->assertCount(1, $this->asked, 'one read for the owner, the admins and the members');
        $this->assertEqualsCanonicalizing(array_map(fn (User $u) => $u->id, array_values($this->people)), $this->asked[0]);
    }
}
