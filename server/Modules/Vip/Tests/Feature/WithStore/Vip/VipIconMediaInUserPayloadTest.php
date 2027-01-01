<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Mall\Models\Ware;
use Tests\TestCase;

/**
 * The identity row draws the VIP icon animated, in the shape of the badge (owner 11-16): the `vip` block of a user answer carries the
 * animated file, its type and the width/height of the still picture next to `vip_img`, only for who wears an icon.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
final class VipIconMediaInUserPayloadTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function png(int $w, int $h): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($w, $h));

        return (string) ob_get_clean();
    }

    private function wear(User $user, array $ware): void
    {
        // the VIP icon shows while the user's level holds the icon privilege (type 10)
        $this->grantBehaviourByVip($user->id, [10]);
        $w = Ware::create($ware + [
            'type' => 10, 'get_type' => 4, 'level' => 0, 'name' => 'vip-icon-media', 'price' => 1, 'expire' => 5, 'enable' => 1,
        ]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 10, 'target_id' => $w->id, 'is_used' => 1, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function needsMedia(): void
    {
        if (! \App\Support\FeatureCalls::has('mall.vip_icon_media')) {
            $this->markTestSkipped('needs the Mall that answers mall.vip_icon_media');
        }
    }

    private function block(User $user): array
    {
        return UserPayload::value(new \stdClass(), 'worn_vip', $user->fresh(), []);
    }

    public function test_an_animated_icon_comes_with_its_file_its_type_and_the_shape_of_the_still_picture(): void
    {
        $this->needsMedia();
        Storage::fake(config('admin.upload.disk'));
        Storage::disk(config('admin.upload.disk'))->put('vipm/badge.png', $this->png(90, 30));
        $user = User::factory()->create();
        $this->wear($user, ['show_img' => 'vipm/badge.png', 'img2' => 'vipm/badge.svga', 'image_type' => 'svga']);

        $block = $this->block($user);

        $this->assertSame('vipm/badge.png', $block['vip_img']);
        $this->assertSame('vipm/badge.svga', $block['vip_anim']);
        $this->assertSame('svga', $block['vip_anim_type']);
        $this->assertSame(3.0, $block['vip_aspect']);
    }

    public function test_an_icon_with_no_animation_says_so_and_an_unreadable_picture_has_no_shape(): void
    {
        $this->needsMedia();
        Storage::fake(config('admin.upload.disk'));
        $user = User::factory()->create();
        $this->wear($user, ['show_img' => 'vipm/missing.png', 'img2' => 'NULL', 'image_type' => 'svga']);

        $block = $this->block($user);

        $this->assertSame('vipm/missing.png', $block['vip_img']);
        $this->assertSame('', $block['vip_anim']);
        $this->assertSame('', $block['vip_anim_type']);
        $this->assertNull($block['vip_aspect']);
    }

    public function test_who_wears_no_icon_gets_no_media_keys(): void
    {
        $block = $this->block(User::factory()->create());

        $this->assertSame(['vip_img' => '', 'colored_name' => ''], $block);
    }
}
