<?php

namespace Modules\Chat\Support\LinkPreview;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Support\ChatRealtime;
use Modules\Chat\Support\RoomKinds;

class UpdateMessageLinkPreview implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(private int $messageId, private int $userId)
    {
    }

    public function handle(LinkPreviews $previews): void
    {
        if (! LinkPreviewSettings::enabled()) {
            return;
        }
        $message = ChatMessage::find($this->messageId);
        $url = $message === null || ($message->user_1_deleted !== null && $message->user_2_deleted !== null) ? null : $this->addressOf($message);
        if ($url === null) {
            return;
        }

        $card = $previews->preview($url, $this->userId);
        if ($card === null) {
            return;
        }

        $fresh = ChatMessage::find($this->messageId);
        if ($fresh === null || $this->addressOf($fresh) !== $url) {
            return;
        }
        ChatMessage::whereKey($this->messageId)->update([
            'link_preview' => json_encode($card, JSON_UNESCAPED_UNICODE),
            'link_preview_image' => LinkPreviews::imageHash($card),
        ]);

        $this->tell($fresh, $card);
    }

    private function addressOf(ChatMessage $message): ?string
    {
        return $message->message === null ? null : LinkPreviews::firstUrl((string) $message->message);
    }

    private function tell(ChatMessage $message, array $card): void
    {
        $room = ChatRoom::find($message->chat_room_id);
        if ($room === null) {
            return;
        }
        $payload = [
            'id' => (int) $message->id,
            'chat_room_id' => (int) $room->id,
            'link_preview' => LinkPreviews::payload($card),
        ];

        try {
            $signal = ['id' => (int) $message->id, 'chat_room_id' => (int) $room->id, 'server_seq' => $message->server_seq === null ? null : (int) $message->server_seq];
            $content = RoomKinds::contentChannelOf($room);
            if (RoomKinds::isDirect($room)) {
                ChatRealtime::batch([
                    [$content, 'link-preview', $payload, null],
                    ...array_map(fn (string $channel) => [$channel, 'link-preview', $signal, null], self::userChannels([(int) $room->user_id, (int) $room->user_id2])),
                ]);

                return;
            }
            if ($content === '') {
                return;
            }
            ChatRealtime::signalMany([$content], 'link-preview', $payload);
            ChatRoomMember::where('chat_room_id', $room->id)->whereIn('status', ['active', 'muted'])->select(['id', 'user_id'])
                ->chunkById(ChatRealtime::CHANNELS_MAX, fn ($members) => ChatRealtime::signalMany(self::userChannels($members->pluck('user_id')->all()), 'link-preview', $signal));
        } catch (\Throwable $e) {
            Log::warning('The link preview event could not be published', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }
    }

    private static function userChannels(array $ids): array
    {
        return array_map(fn (int $id) => 'private-user.' . $id, array_values(array_unique(array_filter(array_map('intval', $ids)))));
    }
}
