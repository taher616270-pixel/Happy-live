<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use App\Services\SettingsService;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\LinkPreview\LinkPreviews;

final class MessageEdit
{
    public const KEY = 'feature.chat.edit_window_minutes';

    public const DEFAULT_MINUTES = 15;

    public const CEILING_MINUTES = 1440;

    public const EVENT = 'message-edited';

    public static function windowMinutes(): int
    {
        $value = (new SettingsService())->get(self::KEY);

        return is_numeric($value) && (int) $value >= 0 && (int) $value <= self::CEILING_MINUTES ? (int) $value : self::DEFAULT_MINUTES;
    }

    public static function windowOpen(ChatMessage $message, int $minutes): bool
    {
        return $minutes >= 1 && $message->created_at !== null && ! $message->created_at->copy()->addMinutes($minutes)->isPast();
    }

    public static function isText(ChatMessage $message): bool
    {
        return ($message->kind ?? 'user') === 'user'
            && $message->type === 'message'
            && ! ShareWire::looksLikeShare((string) $message->message);
    }

    public static function apply(ChatMessage $message, string $text): ?bool
    {
        if ($text === (string) $message->message) {
            return null;
        }

        $fetch = LinkPreviews::followEdit($message, $text) !== null;
        $message->message = $text;
        $message->edited_at = now();
        $message->save();

        return $fetch;
    }

    public static function fetchCard(ChatMessage $message): void
    {
        LinkPreviews::fetchLater($message);
    }

    public static function payload(ChatMessage $message, int $roomId): array
    {
        return [
            'message_id' => (int) $message->id,
            'server_message_id' => (int) $message->id,
            'room_id' => $roomId,
            'server_room_id' => $roomId,
            'message' => $message->message,
            'edited_at' => $message->edited_at?->toIso8601String(),
            'link_preview' => LinkPreviews::payload($message->link_preview),
        ];
    }

    public static function tellPair(ChatMessage $message, ChatRoom $room): void
    {
        $roomId = (int) $room->id;

        try {
            $signals = array_map(
                fn (int $id) => ChatRealtime::listSignal($id, $roomId, null, self::unreadFor($roomId, $id)),
                array_values(array_unique(array_filter([(int) $room->user_id, (int) $room->user_id2]))),
            );
            ChatRealtime::batch([[ChatRealtime::name(ChatChannels::forRoom($room)), self::EVENT, self::payload($message, $roomId), null], ...$signals]);
        } catch (\Throwable $e) {
            Log::warning('The message edit event could not be published', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }
    }

    private static function unreadFor(int $roomId, int $userId): int
    {
        return ChatMessage::where('chat_room_id', $roomId)->where('user_id', '!=', $userId)->where('status', '!=', 'seen')->count();
    }
}
