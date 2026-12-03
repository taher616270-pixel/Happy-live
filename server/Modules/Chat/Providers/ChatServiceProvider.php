<?php

namespace Modules\Chat\Providers;

use App\Admin\Support\HandleActionRegistry;
use Modules\Chat\Http\Middleware\EnsureIdempotentChatMessage;
use Modules\Chat\Contracts\ChatInbox;
use App\Models\User;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Chat\Console\BackfillChatSequenceAndMembers;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatReport;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Http\Services\ChatInboxService;
use Modules\Chat\Listeners\MarkConversationsAsFriends;

class ChatServiceProvider extends ServiceProvider
{
    private string $moduleName = 'Chat';

    private string $moduleNameLower = 'chat';

    public function boot(): void
    {
        \Modules\Chat\Support\UserResourceParts::register();
        \Illuminate\Support\Facades\RateLimiter::for(\Modules\Chat\Support\ForwardLimit::LIMITER, \Modules\Chat\Support\ForwardLimit::limit(...));
        \Illuminate\Support\Facades\RateLimiter::for(\Modules\Chat\Support\EditLimit::LIMITER, \Modules\Chat\Support\EditLimit::limit(...));
        \App\Admin\Support\PanelSlots::register('third_party.pusher.requirements', 'chat_client_events', 'chat', ['setting' => 'Enable client events', 'why' => 'Without Enable client events in the Pusher app settings the chat cannot show "typing..."', 'enable' => true, 'order' => 100]);
        \App\Admin\Support\PanelSlots::register('third_party.pusher.requirements', 'chat_watchlist_events', 'chat', ['setting' => 'Enable watchlist events', 'why' => 'Without Enable watchlist events in the Pusher app settings the chat cannot show who is online', 'enable' => true, 'order' => 101]);
        \App\Support\RealtimeWatchlist::register('chat', fn (User $user): array => \Modules\Chat\Support\ChatPrivacy::visibleToWatchlist(\Modules\Chat\Support\ChatPeers::of((int) $user->id)));

        $this->app->booted(function (): void {
            \App\Admin\Support\PanelSlots::register('vip.privileges', (string) \Modules\Chat\Support\ChatPrivacy::KIND_HIDE_LAST_SEEN, 'chat', ['mode' => 'switch', 'name' => 'chat::feature.privilege_hide_last_seen', 'title' => 'chat::feature.privilege_hide_last_seen_title', 'card_flag' => 'last_active_hidden', 'user_switch' => true]);
            \App\Admin\Support\PanelSlots::register('vip.privileges', (string) \Modules\Chat\Support\ChatPrivacy::KIND_HIDE_READ, 'chat', ['mode' => 'switch', 'name' => 'chat::feature.privilege_hide_read', 'title' => 'chat::feature.privilege_hide_read_title', 'user_switch' => true]);
        });

        \App\Support\UserPayload::register(\Modules\Chat\Support\ChatPrivacy::KEY_HIDE_LAST_SEEN, 'chat', fn (User $u): bool => \Modules\Chat\Support\ChatPrivacy::hidesLastSeen($u));
        \App\Support\UserExtensions::decorate('online_time', fn (User $u, $value) => \Modules\Chat\Support\ChatPrivacy::hidesLastSeen($u) ? null : $value, 'chat');
        if (! \App\Support\Uploads\UploadScopes::has('chat_video')) \App\Support\Uploads\UploadScopes::register(new \App\Support\Uploads\UploadScope('chat_video', 256 * 1024 * 1024, array_keys(\App\Support\Uploads\UploadMimes::PRESIGNABLE), \App\Support\Uploads\UploadScopes::LEGACY_PRESIGN_PREFIX));
        \App\Support\VersionPayload::register('limit_chat_message', 'chat', fn (): int => \Modules\Chat\Support\StrangerMessageCap::max());
        \App\Support\UserPayload::extend('app_settings', 'chat', fn (): array => ['limit_chat_message' => \Modules\Chat\Support\StrangerMessageCap::max(), 'limit_chat_message_unlimited' => \Modules\Chat\Support\StrangerMessageCap::unlimited()]);
        \App\Support\FeatureCalls::register('chat.unread_count', 'chat', fn (int $userId) => app(ChatInbox::class)->unreadCount($userId));
        \App\Support\FeatureCalls::register('chat.send_card', 'chat', fn (int $from, int $to, string $type, array $payload) => app(ChatInbox::class)->sendCard($from, $to, $type, $payload));
        \App\Support\FeatureCalls::register('chat.card', 'chat', fn (int $messageId, string $type) => app(ChatInbox::class)->card($messageId, $type));
        \App\Support\FeatureCalls::register('chat.update_card', 'chat', fn (int $messageId, array $payload) => app(ChatInbox::class)->updateCard($messageId, $payload));
        \App\Support\FeatureCalls::register('gift_place.chat', 'chat', fn (): array => \Modules\Chat\Support\ChatGiftPlace::declaration());
        \App\Support\ProfileUpdateParts::register(
            'chat',
            fn (\App\Models\User $me, \Illuminate\Http\Request $request): array => ['chat_id' => ['nullable', 'string', 'max:255']],
            function (\App\Models\User $me, array $validated): void {
                if (! empty($validated['chat_id'])) {
                    \App\Models\User::query()->whereKey($me->id)->update(['chat_id' => $validated['chat_id']]);
                }
            }
        );
        app()->make(\App\Support\Counters\UnreadCounters::class)->register('message', fn (\App\Models\User $user, $since): int => app(ChatInbox::class)->receivedCount((int) $user->id));
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserSeen::class, fn (\App\Events\Users\UserSeen $event) => app(ChatInbox::class)->markDelivered($event->userId));
        self::registerFeatureRegistrations();
        \App\Admin\Support\PanelSlots::register('db.health_index', 'chat_messages.idx_chatroom_status', 'chat', ['table' => 'chat_messages', 'columns' => 'chat_room_id,status', 'index' => 'idx_chatroom_status']);
        \App\Admin\Support\PanelSlots::register('config.writable_key', 'max_message', 'chat', ['key' => 'max_message']);
        \App\Admin\Support\PanelSlots::register('config.writable_key', 'max_message_unlimited', 'chat', ['key' => 'max_message_unlimited']);
        \App\Admin\Support\PanelSlots::register('config.writable_key', \Modules\Chat\Support\PinLimit::KEY, 'chat', ['key' => \Modules\Chat\Support\PinLimit::KEY, 'positive' => true]);
        \App\Admin\Support\PanelSlots::register('dashboard.section', 'chat', 'chat', [
            'label' => 'Chat',
            'desc' => 'Messages, conversations and reports of the chat',
            'icon' => 'fa-comments',
            'view' => 'chat::dashboard.stats_section',
            'order' => 20,
            'visible' => fn (): bool => request()->segment(1) === 'admin' && (\Encore\Admin\Facades\Admin::user()?->can('chat.browse-statistics') || \Encore\Admin\Facades\Admin::user()?->can('*')),
        ]);
        \App\Support\UserPayload::extend('public_config_keys', 'chat', fn (): array => \Modules\Chat\Http\Controllers\web\ChatSettingController::contactAvailable() ? ['chat_admin_contact_name' => true, 'chat_admin_contact_image' => true] : []);
        \App\Admin\Support\PanelSlots::register('default_screen.option', 'chat', 'chat', [
            'label' => 'Chat',
            'nav_tab' => 3,
            'nav_label' => 'الدردشة / Chat',
            'order' => 30,
            'enabled' => fn () => true,
        ]);
        $this->registerCommands();
        require module_path($this->moduleName, 'Routes/channels.php');
        self::registerHandleActions();
        self::registerUserRelations();
        Event::listen('social.friended', [MarkConversationsAsFriends::class, 'handle']);
        Event::listen('social.unfriended', [MarkConversationsAsFriends::class, 'unfriend']);
        self::registerMiddlewareAliases($this->app->make(Router::class));
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    public static function registerHandleActions(): void
    {
        HandleActionRegistry::register('chat', [
            'deletePermissions' => [
                ChatReport::class => 'chat-report',
            ],
        ]);
    }

    public static function registerUserRelations(): void
    {
        \App\Admin\Support\PanelSlots::register('users.scope', 'chat_messages', 'chat', [
            'apply' => function (object $model, \Illuminate\Http\Request $request, string $screen): void {
                $status = $screen === 'users' ? 'sent' : null;
                if ($request->messages == 'today') {
                    \Modules\Chat\Support\UsersByMessages::constrain($model, 'today', $status);
                }
                if ($request->messages == 'month') {
                    \Modules\Chat\Support\UsersByMessages::constrain($model, 'month', $status);
                }
                if ($request->never_send == 1) {
                    \Modules\Chat\Support\UsersByMessages::constrain($model, 'never');
                }
                if ($request->sent_messages == 1) {
                    \Modules\Chat\Support\UsersByMessages::constrain($model, 'sent');
                }
            },
            'screens' => ['users', 'portal-users'],
        ]);
        User::resolveRelationUsing('chatMessages', fn (User $u) => $u->hasMany(ChatMessage::class));
        User::resolveRelationUsing('chatRoomsAsUser', fn (User $u) => $u->hasMany(ChatRoom::class, 'user_id'));
        User::resolveRelationUsing('chatRoomsAsUser2', fn (User $u) => $u->hasMany(ChatRoom::class, 'user_id2'));
        foreach (['relations_list', 'friend_search'] as $screen) {
            \App\Support\UserInfoSections::relations($screen, 'chat', fn (array $ctx): array => \Modules\Chat\Support\PeopleListChatRooms::relations($ctx));
        }
        \App\Support\UserPayload::extend('relations_list_item', 'chat', fn ($user): array => \Modules\Chat\Support\PeopleListChatRooms::item($user));
        \App\Support\UserExtensions::scope('onlineConversations', function (\Illuminate\Database\Eloquent\Builder $query, $authUserId) {
            return $query->with([
                'chatRoomsAsUser' => function ($q) use ($authUserId) {
                    $q->where('user_id2', $authUserId)
                        ->withCount([
                            'messages as unread_messages_count' => function ($query) use ($authUserId) {
                                $query->where('user_id', '<>', $authUserId)
                                    ->where('status', '<>', 'seen');
                            },
                        ]);
                },
                'chatRoomsAsUser2' => function ($q) use ($authUserId) {
                    $q->where('user_id', $authUserId)
                        ->withCount([
                            'messages as unread_messages_count' => function ($query) use ($authUserId) {
                                $query->where('user_id', '<>', $authUserId)
                                    ->where('status', '<>', 'seen');
                            },
                        ]);
                },
            ]);
        }, 'chat');
        \App\Support\UserPayload::extend('online_user', 'chat', function (User $user): array {
            $chatRoom = $user->chatRoomsAsUser->first() ?? $user->chatRoomsAsUser2->first();

            return ['chat_id' => $chatRoom->id ?? null, 'unread_messages_count' => $chatRoom->unread_messages_count ?? 0];
        });
        \App\Support\UserPayload::extend('user_search_v1', 'chat', function (User $user): array {
            $chatRoom = null;
            if ($user->relationLoaded('chatRoomsAsUser') || $user->relationLoaded('chatRoomsAsUser2')) {
                $chatRoom = $user->chatRoomsAsUser->first() ?? $user->chatRoomsAsUser2->first();
            }

            return ['chat_id' => $chatRoom->id ?? null, 'unread_messages_count' => $chatRoom->unread_messages_count ?? 0];
        });
    }

    public static function registerMiddlewareAliases(Router $router): void
    {
        $router->aliasMiddleware('idempotency', EnsureIdempotentChatMessage::class);
        $router->aliasMiddleware('chat.realtime', \Modules\Chat\Http\Middleware\EnsureChatRealtime::class);
    }

    private function registerCommands(): void
    {
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, fn (\Illuminate\Console\Scheduling\Schedule $schedule) => $schedule->job(new \Modules\Chat\Support\LinkPreview\PurgeLinkPreviewImages())
            ->dailyAt('04:20')
            ->name('chat-purge-link-preview-images')
            ->withoutOverlapping());

        if ($this->app->runningInConsole()) {
            $this->commands([
                BackfillChatSequenceAndMembers::class,
                \Modules\Chat\Console\ReclassifyFriendConversations::class,
            ]);
        }
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(ChatInbox::class, ChatInboxService::class);
    }

    private function registerConfig(): void
    {
        $this->mergeConfigFrom(module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower);
    }

    private function registerViews(): void
    {
        $this->loadViewsFrom(module_path($this->moduleName, 'Resources/views'), $this->moduleNameLower);
    }

    private function registerTranslations(): void
    {
        $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'Resources/lang'));
    }

    public function provides()
    {
        return [];
    }

    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::guard('chat', 'chat', ['api/chat-room', 'api/chat-message', 'api/chat-message-react', 'api/delete-chat-message', 'api/delete-chat-message-forme', 'api/contacts/match', 'api/close-chat', 'api/user-status', 'api/invite-room', 'api/chat/report', 'api/chat/link-preview', 'api/v1/sync/rooms', 'api/v1/rooms', 'api/chatvideo'], ['app_feature' => 'chat']);
        \App\Support\BanRestrictions::register('chat', 'write', ['role' => 'blocks_chat_write', 'label' => 'writing messages']);
        \Illuminate\Support\Facades\Event::listen('social.unblocked', function (int $userId, int $otherId): void {
            try {
                foreach ([[$otherId, $userId], [$userId, $otherId]] as [$to, $peer]) {
                    \Modules\Chat\Support\ChatRealtime::signalMany(['private-user.' . $to], 'chat-unblocked', ['peer_id' => $peer]);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('chat-unblocked signal failed', ['error' => $e->getMessage()]);
            }
        });
    }
}
