<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Modules\Moment\Entities\MomentUserGift;
use Modules\Moment\Transformers\MomentGiftUserResource;
use Tests\TestCase;

/**
 * The gifters of a moment carry the level badges the levels feature answers through its call; the moments name no level relation, and
 * without that feature the badges are empty.
 */
final class MomentGiftersLevelBadgesComeFromTheLevelsCallTest extends TestCase
{
    private function withCalls(array $calls, callable $fn): void
    {
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $property->setAccessible(true);
        $all = $property->getValue();
        $property->setValue(null, $calls);
        try {
            $fn();
        } finally {
            $property->setValue(null, $all);
        }
    }

    private function gifter(): array
    {
        $user = User::factory()->make(['name' => 'QA-GIFTER']);
        $user->id = 424243;
        $row = new MomentUserGift(['num' => 3]);
        $row->setRelation('user', $user);

        return (new MomentGiftUserResource($row))->toArray(request());
    }

    public function test_the_badges_are_what_the_levels_call_answers(): void
    {
        $calls = ['levels.user_badge_image' => ['owner' => 'moments', 'fn' => fn ($u, string $side): string => $side . '.png']];
        $this->withCalls($calls, function () {
            $level = $this->gifter()['level'];
            $this->assertSame('receiver.png', $level['receiver_img']);
            $this->assertSame('sender.png', $level['sender_img']);
            $this->assertSame(3, $this->gifter()['total_num_gift']);
        });
    }

    public function test_without_the_levels_feature_the_badges_are_empty(): void
    {
        $this->withCalls([], function () {
            $level = $this->gifter()['level'];
            $this->assertSame('', $level['receiver_img']);
            $this->assertSame('', $level['sender_img']);
        });
    }

    public function test_the_gift_list_names_no_level_relation(): void
    {
        foreach (['Http/Controllers/MomentUserGiftsController.php', 'Transformers/MomentGiftUserResource.php'] as $file) {
            $code = (string) file_get_contents(base_path('Modules/Moment/' . $file));
            $this->assertStringNotContainsString('receiverLevel', $code, $file);
            $this->assertStringNotContainsString('senderLevel', $code, $file);
            $this->assertStringNotContainsString("'levels.card'", $code, $file);
        }
    }
}
