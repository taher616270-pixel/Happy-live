<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Models\User;
use Illuminate\Routing\Router;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatReport;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Http\Middleware\EnsureIdempotentChatMessage;
use Modules\Chat\Providers\ChatServiceProvider;
use Tests\TestCase;

final class ChatWiringTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HandleActionRegistry::flush();
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    public function test_the_chat_registers_its_panel_delete_permission(): void
    {
        ChatServiceProvider::registerHandleActions();

        $this->assertSame('chat-report', HandleActionPolicy::deletePermissions()[ChatReport::class]);
    }

    public function test_the_idempotency_alias_resolves_to_the_chat_middleware(): void
    {
        $map = $this->app->make(Router::class)->getMiddleware();

        $this->assertSame(EnsureIdempotentChatMessage::class, $map['idempotency']);
    }

    /** owner 11-21: a chat is between people (like WhatsApp), nothing in it is forbidden, so it gives the word filter no field */
    public function test_the_chat_gives_the_word_filter_no_field(): void
    {
        \App\Admin\Support\PanelSlots::forget('text.fields', 'chat');
        ChatServiceProvider::registerFeatureRegistrations();

        $this->assertNull(\App\Admin\Support\PanelSlots::get('text.fields', 'chat'));
    }

    public function test_the_user_relations_resolve_and_the_queries_the_base_runs_still_work(): void
    {
        $user = new User();
        $user->id = 7;

        $rooms = $user->chatRoomsAsUser();
        $this->assertInstanceOf(ChatRoom::class, $rooms->getRelated());
        $this->assertSame('chat_rooms.user_id', $rooms->getQualifiedForeignKeyName());
        $this->assertSame('chat_rooms.user_id2', $user->chatRoomsAsUser2()->getQualifiedForeignKeyName());
        $this->assertInstanceOf(ChatMessage::class, $user->chatMessages()->getRelated());

        User::query()->with(['chatRoomsAsUser', 'chatRoomsAsUser2'])->limit(1)->get();
        $sql = User::query()->whereHas('chatMessages', fn ($q) => $q->where('status', 'sent'))->toSql();
        $this->assertStringContainsString('chat_messages', $sql);
        $this->assertStringContainsString('exists', strtolower($sql));
    }
}
