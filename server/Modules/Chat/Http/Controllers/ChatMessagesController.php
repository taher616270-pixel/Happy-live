<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\Chat\Http\Resources\ChatMessageResource;
use Modules\Chat\Http\Resources\ChatRoomResource;
use App\Models\User;
use Modules\Chat\Http\Services\ChatRoomService;
use Modules\Chat\Http\Services\ChatService;
use Modules\Chat\Http\Services\MessageService;
use Modules\Chat\Http\Requests\ChatStoreRequest;
use Modules\Chat\Http\Requests\DeleteForMeRequest;
use Modules\Chat\Http\Requests\DeleteMessagesRequest;
use Modules\Chat\Http\Requests\UpdateMessageRequest;

class ChatMessagesController extends Controller
{
    public function __construct(public ChatService $chatService, public MessageService $messageService, public ChatRoomService $chatRoomService) {}

    public function store(ChatStoreRequest $request)
    {

        $user = $request->user();

        if ($this->chatService->isUserBlocked($request->user()->id, $request->user_id)) {
            return response()->json([
                'status' => 403,
                'message' => __('chat::api_responses.blocked')
            ], 403);
        }

        $chatRoom = $this->chatRoomService->getOrCreateChatRoom($user, $request->user_id);

        $total_message = $this->chatService->countMessagesByUserInRoom($chatRoom->id, $user->id);

        if ($chatRoom->user_id != $user->id) {
            $user2 = User::withoutProfileAppends()->find($chatRoom->user_id);
        } else {
            $user2 = User::withoutProfileAppends()->find($chatRoom->user_id2);
        }

        $isSelfChat = (int) $request->user_id === (int) $user->id;

        if ($chatRoom->type == 'guest' && \Modules\Chat\Support\StrangerMessageCap::reached((int) $user->id, (int) $request->user_id, $total_message)) {
            return response()->json([
                'status' => 429,
                'code' => 'friendship_required',
                'message' => __("limitChatMessage"),
            ], 429);
        }

        if ($request->hasFile('file')) {
            $validExtensions = \Modules\Chat\Support\ChatMediaLimits::allExtensions();
            foreach (\Modules\Chat\Support\UploadedFiles::list($request->file('file')) as $file) {
                if (!$this->isValidFileExtension($file, $validExtensions)) {
                    return $this->fileValidationErrorResponse();
                }
            }
        }

        $this->messageService->assertMediaAllowed($request);

        $clientKey = trim((string) $request->header('Idempotency-Key', '')) ?: null;

        $messageData = [
            'chat_room_id' => $chatRoom->id,
            'user_id' => $user->id,
            'message' => $request->message,
            'client_key' => $clientKey,
        ];
        $kind = (string) $request->input('type', '');
        if ($kind !== '' && ! in_array($kind, \Modules\Chat\Support\MessageTypes::CORE, true)) {
            $messageData['type'] = $kind;
        }

        $message = $this->chatService->createChatMessage($messageData);

        if (! $message->wasRecentlyCreated) {
            return [
                'message' => new ChatMessageResource(
                    \Modules\Chat\Entities\ChatMessage::find($message->id)
                ),
                'card' => new ChatRoomResource($chatRoom),
            ];
        }


        try {
            $this->messageService->handleFileUpload($request, $chatRoom, $message, $user);

            $response = $this->messageService->handleMessage($request, $message, $user, $user2, $chatRoom);
        } catch (\Throwable $e) {
            $this->chatService->discardIfUnsequenced((int) $message->id);

            throw $e;
        }

        if (!$isSelfChat && $user2 && $user2->current_room_chat != $chatRoom->id) {
            $this->messageService->sendNotification($user2, $message);
        }

        return [
            'message' =>    $response['message_resource'],
            'card' =>  new ChatRoomResource($chatRoom)
        ];
    }

    private function isValidFileExtension($file, $validExtensions)
    {
        $extension = $file->getClientOriginalExtension();

        return in_array($extension, $validExtensions);
    }

    private function fileValidationErrorResponse()
    {
        return response()->json([
            'status' => 404,
            'message' => "File doesn't match our records",
        ], 404);
    }

    public function update(UpdateMessageRequest $request)
    {

        $user = $request->user();
        $response = $this->chatService->updateMessage(
            $request->message_id,
            $request->message,
            $user
        );

        if (is_array($response)) {
            return response()->json($response, $response['status']);
        }

        return new ChatMessageResource($response);
    }

    public function deleteForAll(DeleteMessagesRequest $request)
    {

        $response = $this->chatService->deleteMessages($request->id, $request->user());

        if ($response['status'] !== 200) {
            return response()->json($response, $response['status']);
        }

        return response()->json($response);
    }

    public function deleteForMe(DeleteForMeRequest $request)
    {

        $response = $this->chatService->deleteForUser($request->id, $request->user());

        if ($response['status'] !== 200) {
            return response()->json($response, $response['status']);
        }


        return response()->json($response);
    }
}
