<?php

namespace Modules\Chat\Http\Services;

use Illuminate\Http\Request;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom as EntitiesChatRoom;
use Modules\Chat\Support\RoomKinds;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Http\Repositories\MessageAlbumRepository;
use Modules\Chat\Http\Repositories\MessageRepository;
use Modules\Chat\Http\Resources\ChatMessageResource;
use Modules\Chat\Http\Resources\ChatRoomResource;
use Modules\Chat\Jobs\BroadcastChatMessage;
use App\Services\Media\MediaFileService;
use Illuminate\Support\Facades\Storage;
use Modules\Chat\Support\ChatMediaLimits;
use Modules\Chat\Support\ChatUploads;
use Modules\Chat\Traits\FfmpegTrait;

class MessageService
{
    use FfmpegTrait;

    private const FORWARD_KINDS = ['img' => 'image', 'image' => 'image', 'gif' => 'gif', 'video' => 'video', 'audio' => 'audio', 'voice' => 'audio', 'file' => 'pdf', 'pdf' => 'pdf'];

    protected $messageAlbumRepository;

    public function __construct(
        MessageAlbumRepository $messageAlbumRepository,
        public MessageRepository $messageRepo,
        protected NextServerSeqService $seq,
        protected RoomKinds $groupRooms,
    ) {
        $this->messageAlbumRepository = $messageAlbumRepository;
    }


    public function assertMediaAllowed(Request $request): void
    {
        if ($request->filled('forward_of')) {
            $problem = $this->forwardProblem((int) $request->input('forward_of'), (int) $request->user()?->id);
            if ($problem !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['forward_of' => [$problem]]);
            }

            return;
        }

        $problem = $this->mediaProblem($request);
        if ($problem !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['file' => [$problem]]);
        }
    }

    private function mediaProblem(Request $request): ?string
    {
        if (! \Modules\Chat\Support\UploadedFiles::valid($request->all()['file'] ?? null)) {
            return __('The file could not be read');
        }

        if ($request->hasFile('file')) {
            foreach (\Modules\Chat\Support\UploadedFiles::list($request->file('file')) as $file) {
                $extension = strtolower((string) $file->getClientOriginalExtension());
                $kind = null;
                foreach (ChatMediaLimits::KINDS as $name => $extensions) {
                    if (in_array($extension, $extensions, true)) {
                        $kind = $name;
                    }
                }
                if ($kind === null) {
                    continue;
                }
                if (! ChatMediaLimits::allows($kind)) {
                    return __('This kind of file is switched off in the chat settings');
                }
                $mb = $kind === 'video' ? ChatMediaLimits::videoMb() : ChatMediaLimits::fileMb();
                if ((int) $file->getSize() > $mb * 1024 * 1024) {
                    return __('The file is larger than :mb MB', ['mb' => $mb]);
                }
            }

            return null;
        }

        if (is_string($request->file) && $request->file !== '') {
            $kind = ChatUploads::kindOfType($request->type);
            $ref = (string) $request->file;
        } elseif ($request->video_name) {
            $kind = 'video';
            $ref = (string) $request->video_name;
        } else {
            return null;
        }
        if (! ChatMediaLimits::allows($kind)) {
            return __('This kind of file is switched off in the chat settings');
        }
        $owned = ChatUploads::ownedPath((int) $request->user()?->id, $ref, $kind);
        if ($owned === null) {
            return __('The file could not be read');
        }
        $ref = $owned;
        $mb = $kind === 'video' ? ChatMediaLimits::videoMb() : ChatMediaLimits::fileMb();
        $size = $this->storedSizeBytes($ref);
        if ($size === null) {
            return __('The file could not be read');
        }

        return $size > $mb * 1024 * 1024 ? __('The file is larger than :mb MB', ['mb' => $mb]) : null;
    }

    public function handleFileUpload(Request $request, $chatRoom, $message, $user)
    {
        if ($request->filled('forward_of')) {
            $this->copyForwarded((int) $request->input('forward_of'), $chatRoom, $message, $user);

            return;
        }

        if ($request->hasFile('file')) {
            $files = $request->file('file');
            $validExtensions = ChatMediaLimits::extensions();

            if (!is_array($files)) {
                $this->processSingleFile($files, $validExtensions, $chatRoom, $message, $user, $request->duration);
            } else {
                $this->processMultipleFiles($files, $validExtensions, $chatRoom, $message, $user, $request->duration);
            }

        } elseif (is_string($request->file) && $request->file !== '') {
            $owned = ChatUploads::ownedPath((int) $user->id, $request->file, ChatUploads::kindOfType($request->type));
            if ($owned !== null) {
                $this->processPreUploadedMedia($owned, $request->type, $chatRoom, $message, $user, $request->duration);
            }
        } elseif ($request->video_name) {
            $owned = ChatUploads::ownedPath((int) $user->id, (string) $request->video_name, 'video');
            if ($owned === null || ! ChatMediaLimits::allows('video') || $this->storedSizeExceeds($owned, ChatMediaLimits::videoMb())) {
                return;
            }

            $this->processVideoFile($owned, $chatRoom, $message, $user, $request->duration);
        }
    }

    private function copyForwarded(int $sourceId, $chatRoom, $message, $user): void
    {
        $problem = $this->forwardProblem($sourceId, (int) $user->id);
        if ($problem !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['forward_of' => [$problem]]);
        }
        $source = ChatMessage::with('albums')->find($sourceId);

        $copied = [];
        try {
            foreach ($source->albums as $album) {
                $file = $this->copyStoredFile((string) $album->file, (int) $chatRoom->id, $copied);
                $frame = $album->frame ? $this->copyStoredFile((string) $album->frame, (int) $chatRoom->id, $copied, false) : null;
                $this->messageAlbumRepository->createAlbum($chatRoom, $message, $user, $file, $file, $album->type, $frame);
            }
        } catch (\Throwable $e) {
            Storage::disk(MediaFileService::webDisk())->delete($copied);

            throw $e;
        }

        $message->forceFill([
            'type' => $source->type,
            'message' => $source->message,
            'duration' => $source->duration,
            'forwarded' => true,
        ])->save();
    }

    private function copyStoredFile(string $ref, int $roomId, array &$copied, bool $required = true): ?string
    {
        $disk = Storage::disk(MediaFileService::webDisk());
        foreach ($this->chatFilePaths($ref) as $path) {
            if (! $disk->exists($path)) {
                continue;
            }
            $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
            $target = EntitiesChatRoom::mediaDir($roomId) . '/' . substr(hash('sha256', \Illuminate\Support\Str::random(40) . microtime(true)), 0, 32)
                . (preg_match('/^[a-z0-9]{1,5}$/', $extension) ? '.' . $extension : '');
            $disk->copy($path, $target);
            $copied[] = $target;

            return $target;
        }
        if ($required) {
            throw new \RuntimeException('The file to forward could not be read');
        }

        return null;
    }

    private function forwardProblem(int $sourceId, int $userId): ?string
    {
        $source = ChatMessage::with('albums')->find($sourceId);
        if ($source === null
            || ($source->kind ?? 'user') !== 'user'
            || ! in_array((string) $source->type, \Modules\Chat\Support\MessageTypes::CORE, true)
            || \Modules\Chat\Support\DeletedMessages::goneFor($source, $userId)
            || ! $this->canRead($source->chat_room_id, $userId)) {
            return __('This message cannot be forwarded');
        }
        foreach ($source->albums as $album) {
            $kind = self::FORWARD_KINDS[$album->type] ?? null;
            if ($kind === null) {
                continue;
            }
            if (! ChatMediaLimits::allows($kind)) {
                return __('This kind of file is switched off in the chat settings');
            }
            $size = $this->storedSizeBytes((string) $album->file, true);
            if ($size === null) {
                return __('The file could not be read');
            }
            $mb = $kind === 'video' ? ChatMediaLimits::videoMb() : ChatMediaLimits::fileMb();
            if ($size > $mb * 1024 * 1024) {
                return __('The file is larger than :mb MB', ['mb' => $mb]);
            }
        }

        return null;
    }

    private function canRead(int $roomId, int $userId): bool
    {
        $room = EntitiesChatRoom::find($roomId);
        if ($room === null) {
            return false;
        }
        if ((int) $room->user_id === $userId || (int) $room->user_id2 === $userId) {
            return true;
        }

        return ChatRoomMember::where('chat_room_id', $roomId)->where('user_id', $userId)->whereIn('status', ['active', 'muted'])->exists();
    }

    private function processPreUploadedMedia($fileRef, $wireType, $chatRoom, $message, $user, $duration = null)
    {
        $wireType = in_array($wireType, ['image', 'img', 'gif'], true) ? 'image' : $wireType;

        if (! ChatMediaLimits::allows(ChatUploads::kindOfType($wireType))) {
            return;
        }

        if ($this->storedSizeExceeds((string) $fileRef, $wireType === 'video' ? ChatMediaLimits::videoMb() : ChatMediaLimits::fileMb())) {
            return;
        }

        if ($wireType === 'video') {
            $this->processVideoFile($fileRef, $chatRoom, $message, $user, $duration);
            return;
        }

        $albumType = $wireType === 'image' ? 'img' : 'voice';
        $this->messageAlbumRepository->createAlbum($chatRoom, $message, $user, $fileRef, $fileRef, $albumType);

        $message->type = $albumType;
        if ($albumType === 'voice') {
            $message->message = null;
        }
        if ($albumType === 'voice' && is_scalar($duration)) {
            $message->duration = (string) $duration;
        }
        $message->update();
    }

    private function storedSizeExceeds(string $ref, int $limitMb): bool
    {
        $size = $this->storedSizeBytes($ref);

        return $size === null || $size > $limitMb * 1024 * 1024;
    }

    private function storedSizeBytes(string $ref, bool $chatFilesOnly = false): ?int
    {
        try {
            $disk = Storage::disk(MediaFileService::webDisk());
            foreach ($chatFilesOnly ? $this->chatFilePaths($ref) : $this->diskPathsOf($ref, $disk) as $path) {
                if ($disk->exists($path)) {
                    return (int) $disk->size($path);
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }

    private function chatFilePaths(string $ref): array
    {
        $paths = ChatUploads::candidates($ref);
        $inFolder = array_filter($paths, fn (string $path) => str_starts_with(strtolower($path), strtolower(EntitiesChatRoom::MEDIA_DIR) . '/'));
        $registered = array_diff($paths, $inFolder) === [] ? [] : ChatUploads::registered(array_values(array_diff($paths, $inFolder)));

        return array_values(array_intersect($paths, array_merge($inFolder, $registered)));
    }

    private function diskPathsOf(string $ref, $disk): array
    {
        if (! preg_match('#^https?://#i', $ref)) {
            return array_filter([ltrim($ref, '/')]);
        }
        $path = ltrim((string) parse_url($ref, PHP_URL_PATH), '/');
        $prefix = trim((string) parse_url((string) $disk->url(''), PHP_URL_PATH), '/');
        $paths = [$path];
        if ($prefix !== '' && str_starts_with($path, $prefix . '/')) {
            $paths[] = substr($path, strlen($prefix) + 1);
        }

        return array_filter($paths);
    }

    private function processSingleFile($file, $validExtensions, $chatRoom, $message, $user, $duration = null)
    {
        $extension = $file->getClientOriginalExtension();
        if (!$this->isValidExtension($extension, $validExtensions)) {
            return response()->json(['status' => 404, 'message' => "Invalid file type"], 404);
        }

        if (in_array($extension, ['jpeg', 'jpg', 'png'])) {
            $this->processImageFile($file, $chatRoom, $message, $user);
        } elseif ($extension == 'gif') {
            $this->processGifFile($file, $chatRoom, $message, $user);
        } elseif ($extension == 'mp4' || is_string($file)) {
            $this->processVideoFile($file, $chatRoom, $message, $user, $duration);
        } elseif (in_array($extension, ['mp3', 'wav', 'm4a', 'aac'])) {
            $this->processAudioFile($file, $chatRoom, $message, $user, $duration);
        } elseif ($extension == 'pdf') {
            $this->processPdfFile($file, $chatRoom, $message, $user);
        }
    }

    private function processMultipleFiles($files, $validExtensions, $chatRoom, $message, $user, $duration = null)
    {
        $message->type = 'album';
        $message->update();

        try {
            foreach ($files as $file) {
                $extension = $file->getClientOriginalExtension();
                if ($this->isValidExtension($extension, $validExtensions)) {
                    $this->processSingleFile($file, $validExtensions, $chatRoom, $message, $user, $duration);
                }
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->discardAlbumFiles($message);

            throw $e;
        }
    }

    private function discardAlbumFiles($message): void
    {
        $rows = \Modules\Chat\Entities\MessageAlbum::where('chat_message_id', $message->id)->get();
        Storage::disk(MediaFileService::webDisk())->delete($rows->pluck('file')->merge($rows->pluck('frame'))->filter()->values()->all());
        \Modules\Chat\Entities\MessageAlbum::where('chat_message_id', $message->id)->delete();
    }

    private function isValidExtension($extension, $validExtensions)
    {
        return in_array($extension, $validExtensions);
    }

    private function processImageFile($file, $chatRoom, $message, $user)
    {
        $imageMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        try {
            $file_name = Common::upload(EntitiesChatRoom::mediaDir($chatRoom->id), $file, null, $imageMimes, ChatMediaLimits::fileMb());
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Modules\Chat\Support\ChatLog::logger()->warning('Chat image upload skipped (unsupported image MIME)', [
                'msg' => $e->getMessage(),
                'mime' => method_exists($file, 'getMimeType') ? $file->getMimeType() : null,
                'extension' => method_exists($file, 'getClientOriginalExtension') ? $file->getClientOriginalExtension() : null,
                'chat_room_id' => $chatRoom->id ?? null,
                'message_id' => $message->id ?? null,
            ]);
            return;
        }
        $this->messageAlbumRepository->createAlbum($chatRoom, $message, $user, $file, $file_name, 'img');

        $message->type = 'img';
        $message->update();
    }

    private function processGifFile($file, $chatRoom, $message, $user)
    {
        $fileName = Common::upload(EntitiesChatRoom::mediaDir($chatRoom->id), $file, null, [], ChatMediaLimits::fileMb());
        $this->messageAlbumRepository->createAlbum($chatRoom, $message, $user, $file, $fileName, 'gif');

        $message->type = 'gif';
        $message->message = null;
        $message->update();
    }

    private function processVideoFile($file, $chatRoom, $message, $user, $duration = null)
    {
        if (!is_string($file)) {
            $videoMimes = ['video/mp4', 'video/quicktime', 'video/x-msvideo', 'video/x-matroska', 'video/webm', 'video/3gpp', 'video/3gpp2', 'video/mpeg'];
            $file_name = Common::upload(EntitiesChatRoom::mediaDir($chatRoom->id), $file, null, $videoMimes, ChatMediaLimits::videoMb());
        } else {
            $file_name = $file;
        }

        $name = pathinfo($file_name, PATHINFO_FILENAME);
        $album = $this->messageAlbumRepository->createAlbum($chatRoom, $message, $user, $file, $file_name, 'video');
        $videoPath = $file_name;
        $thumbnailPath = EntitiesChatRoom::mediaDir($chatRoom->id) . '/' . $name . '.jpg';
        if ($this->extract_frame($videoPath, $thumbnailPath)) {
            $album->frame = $thumbnailPath;
            $album->save();
        } else {
            \Modules\Chat\Support\ChatLog::logger()->warning('Chat video sent without a thumbnail', [
                'chat_room_id' => $chatRoom->id ?? null,
                'message_id' => $message->id ?? null,
                'video_path' => $videoPath,
            ]);
        }

        $message->type = 'video';
        $message->duration = $duration;
        $message->update();
    }

    private function processAudioFile($file, $chatRoom, $message, $user, $duration = null)
    {
        $audioMimes = ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/mp4', 'audio/x-m4a', 'audio/m4a', 'video/mp4', 'audio/aac', 'audio/x-aac', 'audio/ogg', 'application/ogg'];
        $file_name = Common::upload(EntitiesChatRoom::mediaDir($chatRoom->id), $file, null, $audioMimes, ChatMediaLimits::fileMb());
        $this->messageAlbumRepository->createAlbum($chatRoom, $message, $user, $file, $file_name, 'voice');

        $message->type = 'voice';
        $message->message = null;
        if (is_scalar($duration)) {
            $message->duration = (string) $duration;
        }
        $message->update();
    }

    private function processPdfFile($file, $chatRoom, $message, $user)
    {
        $file_name = Common::upload(EntitiesChatRoom::mediaDir($chatRoom->id), $file, null, ['application/pdf'], ChatMediaLimits::fileMb());
        $this->messageAlbumRepository->createAlbum($chatRoom, $message, $user, $file, $file_name, 'file');

        $message->type = 'file';
        $message->message = null;
        $message->update();
    }

    public function handleMessage($request, $message, $user, $user2, $chatRoom)
    {
        $this->groupRooms->assertCanPost($user, $chatRoom);

        $this->updateMessageStatus($message, $user2, $chatRoom);

        if ($request->message_id) {
            $this->messageRepo->createMessageReplay($message->id, $request->message_id);
        }

        $cardToFetch = \Modules\Chat\Support\LinkPreview\LinkPreviews::attach($message, $request);

        $this->assignSequenceAndDenormalize($message, $chatRoom, $request);

        $broadcastMessage = $this->messageRepo->findMessageById($message->id);
        $broadcastMessage->loadMissing('user.profile');
        $messageResource = new ChatMessageResource($broadcastMessage);
        $roomResource = new ChatRoomResource($chatRoom);

        $this->dispatchBroadcast($chatRoom, $user, $user2, $messageResource, $roomResource);

        if ($cardToFetch !== null) {
            \Modules\Chat\Support\LinkPreview\LinkPreviews::fetchLater($message);
        }

        return [
            'message_resource' => $messageResource,
            'room_resource' => $roomResource,
        ];
    }

    private function assignSequenceAndDenormalize(ChatMessage $message, EntitiesChatRoom $chatRoom, $request): void
    {
        $clientKey = trim((string) $request->header('Idempotency-Key', '')) ?: null;

        DB::transaction(function () use ($message, $chatRoom, $clientKey) {
            $serverSeq = $this->seq->next($chatRoom->id);

            $message->server_seq = $serverSeq;
            if ($clientKey !== null && $message->client_key === null) {
                $message->client_key = $clientKey;
            }
            $message->save();

            $chatRoom->forceFill([
                'last_message_id' => $message->id,
                'last_message_at' => $message->created_at ?? now(),
            ])->save();

            ChatRoomMember::advanceReadCursor((int) $chatRoom->id, (int) $message->user_id, (int) $serverSeq);
        });
    }

    private function dispatchBroadcast(
        EntitiesChatRoom $chatRoom,
        User $sender,
        ?User $user2,
        ChatMessageResource $messageResource,
        ChatRoomResource $roomResource,
    ): void {
        $messagePayload = (array) $messageResource->toResponse(request())->getData()->data;

        if ($this->groupRooms->fanOut($chatRoom, $sender, $messagePayload)) {
            return;
        }

        $roomPayload = (array) $roomResource->toResponse(request())->getData()->data;
        $job = new BroadcastChatMessage($chatRoom->id, $sender->id, $user2?->id, $messagePayload, $roomPayload, request()->header('X-Socket-ID'));

        try {
            dispatchRealtimeFanOut($job);
        } catch (\Throwable $e) {
            \Modules\Chat\Support\ChatLog::logger()->warning('Chat realtime publish could not be queued', [
                'chat_room_id' => $chatRoom->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function updateMessageStatus(ChatMessage $message, ?User $user2, EntitiesChatRoom $chatRoom)
    {
        if (!$user2) {
            return;
        }

        if ((int) $user2->id === (int) $message->user_id) {
            $this->messageRepo->updateMessageStatus($message, 'seen');

            return;
        }

        if ($user2->online == 1) {
            $condition = ($user2->current_room_chat == $chatRoom->id);

            $status = $condition ? 'seen' : 'received';
            if ($status === 'seen' && \Modules\Chat\Support\ChatPrivacy::hidesRead($user2)) {
                $message->read_hidden = true;
            }
            $this->messageRepo->updateMessageStatus($message, $status);
        }
    }

    private function senderImage(ChatMessage $message): array
    {
        $image = \Modules\Chat\Support\MediaUrl::absolute(\App\Support\Avatar::of($message->user));

        return $image === null ? [] : ['image' => $image];
    }

    public function sendNotification(User $user2, ChatMessage $message)
    {
        if ($user2->is_logout != 1) {
            $notificationId = $this->messageRepo->getUserNotificationId($user2->id);
            if ($notificationId === null) {
                return;
            }

            \Modules\Chat\Jobs\SendChatNotification::dispatch(
                'chat.message',
                [(int) $user2->id],
                [
                    'sender' => (string) $message->user->name,
                    'message' => (string) \Modules\Chat\Support\ShareWire::displayText($message->message),
                ],
                ['messageType' => \Modules\Chat\Support\PushTypes::DIRECT, 'data' => ['chat_room_id' => (string) $message->chat_room_id, 'tag' => 'chat_user_' . $message->user_id] + $this->senderImage($message)],
                $message->user,
            )->onQueue('notification_heavy');
        }
    }
}
