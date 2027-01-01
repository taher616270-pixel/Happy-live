<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Services;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Services\VipPackageRewardKind;
use Tests\TestCase;

/**
 * A VIP level as a reward is drawn in an <img> (charge king page, the super-package screen): the level's `img` is often an animation
 * (.svga), which an <img> cannot show, so the label hands the still `image2` instead.
 */
final class VipRewardLabelGivesTheStillPictureTest extends TestCase
{
    use DatabaseTransactions;

    private function image(?string $img, ?string $image2): ?string
    {
        $id = DB::table('o_vips')->insertGetId([
            'level' => 900 + random_int(1, 90), 'name' => 'QA-REWARD', 'price' => 1,
            'img' => $img, 'image2' => $image2, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (new VipPackageRewardKind())->labels([$id])[$id]['image'];
    }

    /** the path the charge king page really takes: Rewards -> the kind of 'vip' (the older RewardGrant port) -> VipRewardGrant::labels, not VipPackageRewardKind */
    private function imageThroughRewards(?string $img, ?string $image2): ?string
    {
        if (! class_exists(\Modules\Rewards\Support\Rewards::class)) {
            $this->markTestSkipped('needs the Rewards feature');
        }
        $id = DB::table('o_vips')->insertGetId([
            'level' => 900 + random_int(1, 90), 'name' => 'QA-REWARD-R', 'price' => 1,
            'img' => $img, 'image2' => $image2, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return app(\Modules\Rewards\Support\Rewards::class)->label('vip', $id)['image'] ?? null;
    }

    public function test_through_rewards_label_an_animated_img_gives_the_still_image2_never_the_svga(): void
    {
        $this->assertSame('images/still.png', $this->imageThroughRewards('files/svga_qa.svga', 'images/still.png'));
        $this->assertNull($this->imageThroughRewards('files/svga_qa.svga', null));
        $this->assertSame('images/lvl.png', $this->imageThroughRewards('images/lvl.png', 'images/other.png'));
    }

    public function test_an_animated_img_gives_the_still_image2(): void
    {
        $this->assertSame('images/still.png', $this->image('files/anim.svga', 'images/still.png'));
        $this->assertSame('images/still.png', $this->image('files/anim.mp4', 'images/still.png'));
    }

    public function test_an_animated_img_with_no_still_gives_no_picture_never_the_animation(): void
    {
        $this->assertNull($this->image('files/anim.svga', null));
        $this->assertNull($this->image('files/anim.svga', ''));
    }

    public function test_a_still_img_stays_the_picture(): void
    {
        $this->assertSame('images/lvl.png', $this->image('images/lvl.png', 'images/other.png'));
        $this->assertSame('images/lvl.png', $this->image('images/lvl.png', null));
    }

    public function test_no_img_falls_back_to_the_still_image2(): void
    {
        $this->assertSame('images/still.png', $this->image(null, 'images/still.png'));
    }
}
