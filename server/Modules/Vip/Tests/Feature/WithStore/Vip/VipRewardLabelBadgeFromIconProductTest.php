<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Services\VipKind;
use Modules\Vip\Services\VipPackageRewardKind;
use Modules\Vip\Services\VipRewardGrant;
use Tests\TestCase;

/**
 * A level as a prize in the charge / weekly-star events is drawn by `EventPrizes::tiles`, which reads `media` (the raw `img` of the level, even an
 * animation) and `badge` (the still picture of the level's badge = the picture of its VIP icon product). A level whose `img` is an .svga with no
 * `image2` gave an empty picture and nothing else.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
final class VipRewardLabelBadgeFromIconProductTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;
    use DatabaseTransactions;

    protected array $needsFeatures = ['Vip'];

    private int $next = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->next = random_int(100, 200);
    }

    private function level(?string $img, ?string $image2): array
    {
        $level = $this->next++;
        $id = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'QA-BADGE', 'price' => 1, 'expire' => 30,
            'img' => $img, 'image2' => $image2, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $level];
    }

    private function icon(int $level, array $over = []): int
    {
        return (int) DB::table('wares')->insertGetId($over + [
            'name' => 'qa-icon-' . uniqid(), 'type' => 12, 'get_type' => 1, 'level' => $level, 'enable' => 1, 'is_active_for_vip' => 1,
            'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => 'qa/badge.png', 'img2' => 'qa/badge.svga', 'image_type' => 'svga',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string,array> the label of the same level as each of the three label makers gives it */
    private function labelsOf(int $id): array
    {
        return [
            'package' => (new VipPackageRewardKind())->labels([$id])[$id] ?? [],
            'kind' => (new VipKind())->labels([$id])[$id] ?? [],
            'grant' => (new VipRewardGrant())->labels([$id])[$id] ?? [],
        ];
    }

    public function test_an_svga_img_with_no_image2_gives_media_and_the_icon_badge(): void
    {
        [$id, $level] = $this->level('files/lvl.svga', null);
        $this->icon($level);

        foreach ($this->labelsOf($id) as $maker => $label) {
            $this->assertSame('files/lvl.svga', $label['media'] ?? null, "$maker: media is the raw img, even an svga");
            $this->assertSame('qa/badge.png', $label['badge'] ?? null, "$maker: the badge is the still of the level's icon product");
            $this->assertNull($label['image'], "$maker: image keeps meaning the still picture of the level only");
            $this->assertSame('QA-BADGE', $label['name'], "$maker: the old name stays");
        }
    }

    public function test_a_disabled_icon_product_is_not_the_badge_and_the_level_still_falls_back(): void
    {
        [$id, $level] = $this->level('files/lvl.svga', 'images/still.png');
        $this->icon($level, ['enable' => 2]);

        $this->assertSame('images/still.png', (new VipKind())->labels([$id])[$id]['badge']);
    }

    public function test_a_level_with_no_icon_product_falls_back_to_its_own_still_or_null(): void
    {
        [$a] = $this->level('files/lvl.svga', 'images/still.png');
        [$b] = $this->level('files/lvl.svga', null);

        $this->assertSame('images/still.png', (new VipPackageRewardKind())->labels([$a])[$a]['badge']);
        $this->assertNull((new VipPackageRewardKind())->labels([$b])[$b]['badge']);
        $this->assertSame('files/lvl.svga', (new VipPackageRewardKind())->labels([$b])[$b]['media']);
    }

    public function test_an_old_stopped_icon_product_is_not_the_badge_the_current_one_is(): void
    {
        [$id, $level] = $this->level('files/lvl.svga', 'images/still.png');
        $this->icon($level, ['is_active_for_vip' => 0, 'show_img' => 'qa/old.png']);
        $this->icon($level, ['show_img' => 'qa/current.png']);

        foreach ($this->labelsOf($id) as $maker => $label) {
            $this->assertSame('qa/current.png', $label['badge'], $maker);
        }
    }

    public function test_only_a_stopped_icon_product_gives_the_still_of_the_level(): void
    {
        [$id, $level] = $this->level('files/lvl.svga', 'images/still.png');
        $this->icon($level, ['is_active_for_vip' => 0, 'show_img' => 'qa/old.png']);

        foreach ($this->labelsOf($id) as $maker => $label) {
            $this->assertSame('images/still.png', $label['badge'], $maker);
        }
    }

    public function test_two_running_icon_products_give_the_one_with_the_smaller_id(): void
    {
        [$id, $level] = $this->level('files/lvl.svga', null);
        $first = $this->icon($level, ['show_img' => 'qa/first.png']);
        $this->icon($level, ['show_img' => 'qa/second.png']);

        $this->assertLessThan(DB::table('wares')->where('level', $level)->where('show_img', 'qa/second.png')->value('id'), $first);
        $this->assertSame('qa/first.png', (new VipKind())->labels([$id])[$id]['badge']);
    }
}
