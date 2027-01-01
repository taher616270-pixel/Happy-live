<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use Modules\Mall\Repositories\WareRepository;
use App\Domain\Services\HomeService;
use Modules\Mall\Support\UserPackHelper;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Modules\Mall\Models\Ware;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Repositories\OvipRepository;
use Tests\TestCase;

/**
 * U3 (#1282), the VIP and store answers the base now asks through ports: `vip.images` (the VIP levels with their frame and intro,
 * for HomeService::imageIndex) and the `worn_vip` / `worn_look` payloads of the user resources (vip_img, colored_name, bubble,
 * bubble_id). The real providers (no registry is flushed), real rows, compared with what the base computed inline before the move
 * (the loop over OvipRepository + WareRepository, and the UserPackHelper calls the resources made).
 */
final class VipImagesAndWornVipRealRowsTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    private int $level;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $free = array_values(array_diff(range(40, 120), array_map('intval', $taken)));
        $this->assertNotEmpty($free);
        $this->level = $free[array_rand($free)];
    }

    private function ware(int $type, int $getType, array $extra = []): Ware
    {
        return Ware::create($extra + [
            'type' => $type, 'get_type' => $getType, 'level' => $this->level, 'name' => "u3-{$type}", 'price' => 1,
            'expire' => 5, 'enable' => 1, 'show_img' => "u3/{$type}.png", 'img1' => "u3/{$type}-1.png", 'img2' => "u3/{$type}-2.png",
        ]);
    }

    private function pack(User $user, Ware $ware): void
    {
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $ware->type, 'target_id' => $ware->id, 'is_used' => 1, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the body HomeService::imageIndex had before the move, word for word */
    private function oldVipImages()
    {
        $vip_images = app(OvipRepository::class)->getOvip();

        $levels = $vip_images->pluck('level')->unique()->values()->all();
        $waresMap = app(WareRepository::class)->getWithTypesAndLevels([4, 6], $levels);

        foreach ($vip_images as $k => &$image) {
            $frame = $waresMap[4][$image->level] ?? null;
            $intro = $waresMap[6][$image->level] ?? null;
            $image->frame = $frame ? $frame->makeHidden(['type', 'level']) : null;
            $image->intro = $intro ? $intro->makeHidden(['type', 'level']) : null;
        }
        unset($image);

        return $vip_images;
    }

    public function test_the_vip_feature_registers_images_and_the_store_registers_the_worn_payloads(): void
    {
        $this->assertTrue(UserPayload::has('membership_images'));
        foreach (['worn_vip', 'worn_look', 'worn_pack'] as $key) {
            $this->assertTrue(UserPayload::has($key), "{$key} is registered by the store at boot");
        }
    }

    public function test_the_vip_levels_come_with_their_frame_and_intro_exactly_as_before(): void
    {
        DB::table('o_vips')->insert(['level' => $this->level, 'name' => 'u3-vip', 'price' => 5, 'expire' => 30, 'img' => 'ovip/u3.png', 'created_at' => now(), 'updated_at' => now()]);
        $frame = $this->ware(4, 1);
        $intro = $this->ware(6, 1);

        $new = app(HomeService::class)->imageIndex()['vip_images'];
        $old = $this->oldVipImages();

        $this->assertSame(json_encode($old), json_encode($new));
        $row = collect($new)->firstWhere('level', $this->level);
        $this->assertNotNull($row, 'our level is in the list');
        $this->assertSame($frame->id, $row->frame->id);
        $this->assertSame($intro->id, $row->intro->id);
        $this->assertArrayNotHasKey('type', $row->frame->toArray(), 'type and level are hidden on the frame');
    }

    public function test_a_level_without_frame_or_intro_still_lists_with_nulls(): void
    {
        DB::table('o_vips')->insert(['level' => $this->level, 'name' => 'u3-vip-bare', 'price' => 5, 'expire' => 30, 'img' => 'ovip/bare.png', 'created_at' => now(), 'updated_at' => now()]);

        $new = app(HomeService::class)->imageIndex()['vip_images'];

        $row = collect($new)->firstWhere('level', $this->level);
        $this->assertNull($row->frame);
        $this->assertNull($row->intro);
        $this->assertSame(json_encode($this->oldVipImages()), json_encode($new));
    }

    public function test_the_user_resource_shows_the_vip_icon_coloured_name_and_bubble_the_helpers_gave(): void
    {
        $user = User::factory()->create();
        $icon = $this->ware(10, 4, ['level' => 0]);
        $bubble = $this->ware(5, 4, ['level' => 0]);
        foreach ([$icon, $bubble] as $w) {
            $this->pack($user, $w);
        }
        // the coloured name is a flag on the running VIP's level and its colour is the privilege's (#1309 phase 3), no longer a pack
        $this->grantBehaviourByVip($user->id, [18], [18 => '#123456']);
        $user = $user->fresh();

        $wanted = [
            'vip_img' => UserPackHelper::getVipIcon($user),
            'colored_name' => UserPackHelper::getColorName($user),
            'bubble' => UserPackHelper::getBubbleImage($user),
            'bubble_id' => UserPackHelper::getBubbleId($user),
        ];
        $this->assertSame('u3/10.png', $wanted['vip_img'], 'the fixture really wears the icon');
        $this->assertSame((string) $bubble->id, (string) $wanted['bubble_id']);
        $this->assertSame('#123456', $wanted['colored_name'], 'and a coloured name');

        $payload = UserPayload::value(new \stdClass(), 'worn_vip', $user, []);
        $this->assertSame(['vip_img' => $wanted['vip_img'], 'vip_anim' => \App\Support\FeatureCalls::has('mall.vip_icon_media') ? 'u3/10-2.png' : '', 'vip_anim_type' => '', 'vip_aspect' => null, 'colored_name' => $wanted['colored_name']], $payload);

        $look = UserPayload::value(new \stdClass(), 'worn_look', $user, []);
        $this->assertSame($wanted['bubble'], $look['bubble']);
        $this->assertSame($wanted['bubble_id'], $look['bubble_id']);

        $array = (new UserResource($user))->toArray(request());
        $this->assertSame($wanted['vip_img'], $array['vip']['vip_img']);
        $this->assertSame($wanted['colored_name'], $array['vip']['colored_name']);
        $this->assertSame($wanted['bubble'], $array['bubble']);
        $this->assertSame($wanted['bubble_id'], $array['bubble_id']);
    }

    public function test_a_user_who_wears_nothing_gets_the_empty_answers(): void
    {
        $user = User::factory()->create()->fresh();

        $array = (new UserResource($user))->toArray(request());

        $this->assertSame('', $array['vip']['vip_img']);
        $this->assertSame('', $array['vip']['colored_name']);
        $this->assertSame('', $array['bubble']);
        $this->assertSame('', $array['bubble_id']);
    }
}
