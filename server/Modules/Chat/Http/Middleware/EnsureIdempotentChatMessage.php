<?php

namespace Modules\Chat\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Http\Resources\ChatMessageResource;
use Modules\Chat\Http\Resources\ChatRoomResource;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotentChatMessage
{
    public function handle(Request $request, Closure $next): Response
    {
        $clientKey = trim((string) $request->header('Idempotency-Key', ''));

        if ($clientKey === '') {
            return $next($request);
        }

        $user = $request->user();
        $recipientId = $request->input('user_id');

        if (!$user || !$recipientId) {
            return $next($request);
        }

        $room = ChatRoom::betweenUsers($user->id, $recipientId)->first();

        if (!$room) {
            return $next($request);
        }

        $existing = ChatMessage::where('chat_room_id', $room->id)
            ->where('client_key', $clientKey)
            ->first();

        if (!$existing) {
            return $next($request);
        }

        return response()->json([
            'message' => new ChatMessageResource($existing),
            'card' => new ChatRoomResource($room),
        ]);
    }
}
