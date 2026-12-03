<?php

namespace Modules\Chat\Http\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Http\Resources\ChatMessageResource;
use Modules\Chat\Http\Resources\ChatRoomResource;

class ChatCardService
{
    public function __construct(private readonly NextServerSeqService $seq)
    {
    }

    public function send(int $fromUserId, int $toUserId, string $cardType, array $payload): int
    {
        return $this->deliver($fromUserId, $toUserId, ['message' => json_encode($payload), 'type' => $cardType]);
    }

    private function deliver(int $fromUserId, int $toUserId, array $attributes): int
    {
        $receiver = User::find($toUserId);
        if (! $receiver) {
            throw new \InvalidArgumentException('user not found');
        }

        return DB::transaction(function () use ($fromUserId, $toUserId, $attributes, $receiver) {
            $conversation = ChatRoom::betweenOrCreate($fromUserId, $toUserId);
            if ($conversation->wasRecentlyCreated) {
                User::whereKey($fromUserId)->update(['current_room_chat' => $conversation->id]);
            }

            $status = 'sent';
            if ($receiver->online == 1 && $receiver->current_room_chat == $conversation->id) {
                $status = 'seen';
            } elseif ($receiver->online == 1) {
                $status = 'received';
            }

            $message = ChatMessage::create($attributes + [
                'chat_room_id' => $conversation->id,
                'user_id' => $fromUserId,
                'status' => $status,
                'read_hidden' => $status === 'seen' && \Modules\Chat\Support\ChatPrivacy::hidesRead($receiver),
            ]);

            $message->server_seq = $this->seq->next($conversation->id);
            $message->save();

            ChatRoomMember::advanceReadCursor((int) $conversation->id, $fromUserId, (int) $message->server_seq);

            $conversation->forceFill([
                'last_message_id' => $message->id,
                'last_message_at' => $message->created_at ?? now(),
            ])->save();

            DB::afterCommit(fn () => $this->broadcast($fromUserId, $receiver, $conversation, $message));

            return (int) $message->id;
        });
    }

    public function update(ChatMessage $message, array $payload): void
    {
        $message->message = json_encode($payload);
        $message->save();

        $conversation = ChatRoom::find($message->chat_room_id);
        $receiver = $conversation ? User::find((int) $conversation->user_id === (int) $message->user_id ? $conversation->user_id2 : $conversation->user_id) : null;
        if ($conversation && $receiver) {
            DB::afterCommit(fn () => $this->broadcast((int) $message->user_id, $receiver, $conversation, $message, false));
        }
    }

    private function broadcast(int $fromUserId, User $receiver, ChatRoom $conversation, ChatMessage $message, bool $signalList = true): void
    {
        try {
            $request = request();
            if ((int) $request->user()?->id !== $fromUserId) {
                $request = Request::create('/');
                $request->setUserResolver(fn () => User::find($fromUserId));
            }
            $conversationData = $signalList ? (new ChatRoomResource($conversation))->toResponse($request)->getData()->data : null;
            $messageData = (new ChatMessageResource($message))->toResponse($request)->getData()->data;
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        try {
            \Modules\Chat\Support\ChatRealtime::batch([
                [\Modules\Chat\Support\ChatRealtime::name(\Modules\Chat\Support\ChatChannels::forRoom($conversation)), 'message', (array) $messageData, null],
                ...($signalList ? [\Modules\Chat\Support\ChatRealtime::listSignal(
                    (int) $receiver->id,
                    (int) $conversation->id,
                    $message->server_seq !== null ? (int) $message->server_seq : null,
                    (int) ($conversationData?->unread_message ?? 1),
                )] : []),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
