<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Modules\Moment\Transformers\UserResource;
use Tests\TestCase;

/**
 * The author card of a moment (frame, coloured name, VIP badge) is what the bag and the VIP feature answer through the user payload; the moments
 * read no inventory class. Without those features the card carries the empty look, and the chat fields the app never read are not in it.
 */
final class MomentAuthorCardUsesTheUserPayloadTest extends TestCase
{
    private function withParts(array $keep, callable $fn): void
    {
        $property = new \ReflectionProperty(UserPayload::class, 'parts');
        $property->setAccessible(true);
        $all = $property->getValue();
        $property->setValue(null, array_intersect_key($all, array_flip($keep)));
        try {
            $fn();
        } finally {
            $property->setValue(null, $all);
        }
    }

    private function card(): array
    {
        $user = User::factory()->make(['name' => 'QA-CARD-USER']);
        $user->id = 424242;

        return (new UserResource($user))->toArray(request());
    }

    public function test_without_the_bag_and_the_vip_the_card_has_the_empty_look(): void
    {
        $this->withParts([], function () {
            $card = $this->card();

            $this->assertSame('', $card['frame']);
            $this->assertSame('0', $card['frame_id']);
            $this->assertFalse($card['has_color_name']);
            $this->assertSame('', $card['color_name']);
            $this->assertSame(['vip_img' => '', 'colored_name' => ''], $card['new_vip']);
        });
    }

    public function test_what_the_bag_and_the_vip_answer_is_what_the_card_carries(): void
    {
        $this->withParts([], function () {
            UserPayload::register('worn_pack', 'moments', fn (User $u): array => ['frame' => 'f.png', 'frame_id' => '7', 'has_color_name' => true, 'colored_name' => 'gold']);
            UserPayload::register('worn_vip', 'moments', fn (User $u): array => ['vip_img' => 'v.png', 'colored_name' => 'gold']);

            $card = $this->card();

            $this->assertSame(['f.png', '7', true, 'gold'], [$card['frame'], $card['frame_id'], $card['has_color_name'], $card['color_name']]);
            $this->assertSame(['vip_img' => 'v.png', 'colored_name' => 'gold'], $card['new_vip']);
        });
    }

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

    public function test_the_card_names_no_level_numbers(): void
    {
        $card = $this->card();

        foreach (['receiver_level', 'sender_level', 'senderLevel', 'reciverLevel'] as $key) {
            $this->assertArrayNotHasKey($key, $card, $key);
        }
    }

    public function test_the_level_badges_and_the_vip_flag_are_what_the_features_answer_and_empty_without_them(): void
    {
        $this->withCalls([], fn () => $this->withParts([], function () {
            $card = $this->card();
            $this->assertSame('', $card['receiver_img']);
            $this->assertSame('', $card['sender_img']);
            $this->assertSame(0, $card['vip']);
        }));

        $calls = ['levels.user_badge_image' => ['owner' => 'moments', 'fn' => fn ($u, string $side): string => $side . '.png']];
        $this->withCalls($calls, fn () => $this->withParts([], function () {
            UserPayload::register('worn_vip', 'moments', fn (User $u): array => ['vip_img' => 'v.png', 'colored_name' => '']);
            $card = $this->card();
            $this->assertSame('receiver.png', $card['receiver_img']);
            $this->assertSame('sender.png', $card['sender_img']);
            $this->assertSame(1, $card['vip']);
        }));
    }

    public function test_the_card_has_no_chat_fields(): void
    {
        $this->assertArrayNotHasKey('chat_id', $this->card());
        $this->assertArrayNotHasKey('unread_messages_count', $this->card());
    }
}
