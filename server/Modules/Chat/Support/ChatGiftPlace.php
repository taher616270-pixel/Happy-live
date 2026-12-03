<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use App\Models\User;
use Modules\Chat\Contracts\ChatInbox;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Http\Services\ChatService;

final class ChatGiftPlace
{
    public const KIND = 'chat';

    public const CARD_TYPE = 'gift';

    public static function declaration(): array
    {
        return [
            'id_column' => null,
            'bucket' => self::KIND,
            'send_check' => fn (User $sender, int $chatId, int $toUid): ?User => self::receiver($sender, $chatId, $toUid),
            'send_record' => function (User $sender, User $receiver, int $chatId, object $gift, int $number, string $source): void {
                $id = app(ChatInbox::class)->sendCard((int) $sender->id, (int) $receiver->id, self::CARD_TYPE, [
                    'gift_id' => (int) $gift->id,
                    'name' => (string) $gift->name,
                    'img' => (string) ($gift->img ?? ''),
                    'show_img' => (string) ($gift->show_img ?? ''),
                    'price' => (int) $gift->price,
                    'num' => $number,
                    'source' => $source,
                ]);
                if (! $id) {
                    throw new \RuntimeException('the gift card could not be written to the conversation');
                }
            },
        ];
    }

    public static function refusesDelete(array $ids): ?array
    {
        if (! ChatMessage::query()->whereIn('id', array_map('intval', $ids))->where('type', self::CARD_TYPE)->exists()) {
            return null;
        }

        return ['status' => 422, 'message' => __('This card is the record of a payment and cannot be deleted for everyone.')];
    }

    public static function receiver(User $sender, int $chatId, int $toUid): ?User
    {
        $conversation = ChatRoom::query()->find($chatId);
        if (! $conversation || ! $conversation->user_id || ! $conversation->user_id2 || ! in_array((string) $conversation->type, ['friends', 'guest'], true)) {
            return null;
        }
        $mine = (int) $sender->id;
        if ($mine !== (int) $conversation->user_id && $mine !== (int) $conversation->user_id2) {
            return null;
        }
        $other = $mine === (int) $conversation->user_id ? (int) $conversation->user_id2 : (int) $conversation->user_id;
        $service = app(ChatService::class);
        if ($other !== $toUid || $service->isUserBlocked($other, $mine) || $service->isUserBlocked($mine, $other)) {
            return null;
        }

        return User::query()->find($other);
    }
}
