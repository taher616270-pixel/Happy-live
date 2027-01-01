<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use App\Services\AppFeatureService;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Models\Ware;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * `GET api/vip/identity`: the guards that keep a badge from leaking (an ended VIP, an icon not worn, a deleted or missing user all answer the
 * same empty shape), and what the door refuses (the switch off, a hostile list, the 121st call in a minute).
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
final class VipIdentityGuardsTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;
    use \Modules\Vip\Tests\Support\RequiresTheStore;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected array $needsFeatures = ['Vip'];

    private const EMPTY = ['vip_img' => '', 'vip_anim' => '', 'vip_anim_type' => '', 'vip_aspect' => null];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('app_features')->update(['status' => 1]);
        AppFeatureService::forgetStatus('vip');
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs($this->makeUser());
    }

    private function ware(): int
    {
        return (int) Ware::create([
            'type' => 10, 'get_type' => 4, 'level' => 0, 'name' => 'vip-guard-' . uniqid(), 'price' => 1, 'expire' => 5, 'enable' => 1,
            'show_img' => 'vipguard/badge.png', 'img2' => 'vipguard/badge.svga', 'image_type' => 'svga',
        ])->id;
    }

    private function wear(User $user, ?int $vipExpire = null, int $worn = 1): void
    {
        $this->grantBehaviourByVip($user->id, [10], [], $vipExpire);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 10, 'target_id' => $this->ware(), 'is_used' => $worn, 'using' => $worn, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ask(array $ids, ?string $raw = null)
    {
        return $this->getJson('/api/vip/identity?' . ($raw ?? http_build_query(['user_ids' => $ids])));
    }

    public function test_an_ended_vip_an_icon_not_worn_a_deleted_user_and_a_missing_id_all_answer_the_same_empty_shape(): void
    {
        if (! FeatureCalls::has('mall.vip_icons_media')) {
            $this->markTestSkipped('needs the Mall that answers mall.vip_icons_media');
        }
        $ended = User::factory()->create();
        $this->wear($ended, time() - 100);
        $unworn = User::factory()->create();
        $this->wear($unworn, null, 0);
        $deleted = User::factory()->create();
        $this->wear($deleted);
        $deleted->delete();
        $live = User::factory()->create();
        $this->wear($live);

        $rows = $this->ask([$ended->id, $unworn->id, $deleted->id, $live->id, 99999999])->assertOk()->json('data');

        $this->assertSame(self::EMPTY, $rows[(string) $ended->id], 'his VIP ended');
        $this->assertSame(self::EMPTY, $rows[(string) $unworn->id], 'he does not wear the icon');
        $this->assertSame(self::EMPTY, $rows[(string) $deleted->id], 'he is deleted');
        $this->assertSame(self::EMPTY, $rows['99999999'], 'nobody has this id');
        $this->assertSame('vipguard/badge.png', $rows[(string) $live->id]['vip_img'], 'the one who wears it gets it (the guards are not a blanket refusal)');
        $this->assertSame(['vip_img', 'vip_anim', 'vip_anim_type', 'vip_aspect'], array_keys($rows[(string) $live->id]));
    }

    public function test_a_hostile_list_is_refused_with_422(): void
    {
        foreach ([
            'user_ids[]=abc', 'user_ids[]=1.5', 'user_ids[]=1e3', 'user_ids[]=%00', 'user_ids[]=1%20OR%201=1', 'user_ids[]=9223372036854775808',
            'user_ids[]=0', 'user_ids[]=-1',
            'user_ids[][]=1', 'user_ids=5', 'user_ids[]=',
        ] as $raw) {
            $this->ask([], $raw)->assertStatus(422);
        }
        $this->ask(array_fill(0, 50, 5))->assertOk();
    }

    public function test_an_id_below_one_is_refused_by_the_minimum_and_a_non_integer_by_the_type(): void
    {
        $this->assertArrayHasKey('user_ids.0', $this->ask([], 'user_ids[]=0&user_ids[]=7')->assertStatus(422)->json('fields'));
        $this->assertArrayHasKey('user_ids.1', $this->ask([], 'user_ids[]=7&user_ids[]=-3')->assertStatus(422)->json('fields'));
        $this->assertArrayHasKey('user_ids.1', $this->ask([], 'user_ids[]=7&user_ids[]=1.5')->assertStatus(422)->json('fields'));
        $this->assertArrayHasKey('user_ids.1', $this->ask([], 'user_ids[]=7&user_ids[]=abc')->assertStatus(422)->json('fields'));
    }

    public function test_the_switch_off_closes_the_door(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'vip'], ['status' => 0]);
        AppFeatureService::forgetStatus('vip');

        $response = $this->ask([1]);

        $this->assertFalse((bool) $response->json('success'));
        $this->assertNull($response->json('data.1'), 'no badge row leaves a closed feature');
    }

    public function test_the_identity_route_carries_the_api_group_limit_and_no_other_throttle(): void
    {
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/api/vip/identity', 'GET'));
        $throttles = array_values(array_filter(app('router')->gatherRouteMiddleware($route), fn ($m) => is_string($m) && str_contains($m, 'ThrottleRequests')));

        $this->assertSame(['Illuminate\Routing\Middleware\ThrottleRequests' . ':api'], $throttles, 'one limit only: a route limit wider than the group one is dead');
    }

    public function test_the_91st_call_in_a_minute_is_429_the_api_group_limit_bites_before_the_route_one_of_120(): void
    {
        for ($i = 1; $i <= 90; $i++) {
            $this->ask([1])->assertOk();
        }

        $this->ask([1])->assertStatus(429);
    }
}
