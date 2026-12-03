<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Support\MessageTypes;
use Tests\TestCase;

final class ChatMessageTypesSlotTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    private User $me;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->giveTheChatItsPusherKeys();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        $this->me = User::factory()->create(['is_logout' => 0]);
        $this->other = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($this->me);
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(MessageTypes::PLACE, 'fake_share');
        PanelSlots::forget(MessageTypes::PLACE, 'fake_strict');
        parent::tearDown();
    }

    private function send(array $body, array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('api/Chat-Message', ['user_id' => $this->other->id] + $body, $headers);
    }

    public function test_a_unregistered_share_kind_without_the_reels_feature_is_refused_and_not_stored(): void
    {
        $before = ChatMessage::count();

        $this->send(['type' => 'unregistered_share', 'message' => 'share_x:KEY:a card' . "\n" . ':12:Card'])
            ->assertStatus(422)->assertJsonPath('fields.type.0', 'This kind of message is not supported');

        $this->assertSame($before, ChatMessage::count());
    }

    public function test_the_refusal_speaks_arabic_to_an_arabic_reader(): void
    {
        $this->send(['type' => 'unregistered_share', 'message' => 'x'], ['X-localization' => 'ar'])
            ->assertStatus(422)->assertJsonPath('fields.type.0', 'هذا النوع من الرسائل غير مدعوم');
    }

    public function test_the_chats_own_kinds_are_accepted(): void
    {
        foreach (['message', 'text'] as $type) {
            $this->send(['type' => $type, 'message' => 'hello ' . $type])->assertOk();
        }
        $this->send(['message' => 'no type at all'])->assertOk();
    }

    public function test_a_kind_a_feature_registered_is_accepted(): void
    {
        MessageTypes::register('fake_share', 'chat', []);

        $this->send(['type' => 'fake_share', 'message' => 'anything the fake feature sends'])->assertOk();
        $this->assertSame(1, ChatMessage::where('user_id', $this->me->id)->where('type', 'fake_share')->count());
    }

    public function test_a_kind_registered_with_rules_has_its_body_checked(): void
    {
        MessageTypes::register('fake_strict', 'chat', ['regex:/^fake:\d+$/']);

        $this->send(['type' => 'fake_strict', 'message' => 'not the shape'])->assertStatus(422);
        $this->send(['type' => 'fake_strict', 'message' => 'fake:42'])->assertOk();
    }

    public function test_the_kinds_of_a_feature_that_is_off_are_not_accepted(): void
    {
        MessageTypes::register('fake_share', 'some_feature', []);
        Cache::put('app_feature_status_some_feature', false);
        \App\Support\FeatureSwitch::flush();

        $this->assertNotContains('fake_share', MessageTypes::accepted());
        $this->send(['type' => 'fake_share', 'message' => 'x'])->assertStatus(422);
    }
}
