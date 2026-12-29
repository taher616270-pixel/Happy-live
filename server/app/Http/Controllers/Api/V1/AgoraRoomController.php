<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\AgoraRoomEvent;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Support\Agora\AgoraRtcToken;
use App\Support\UserPayload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Agora voice layer's server side, in the base (the VoiceRooms module is
 * signed and untouched).
 *
 * Parity rule (owner's order): this layer carries exactly the powers the UTD
 * kit layer carries in the room — no more. Roles are the kit's three: host
 * (room owner), admin (room_administrators, granular powers the owner
 * picked; null = all), audience. Every moderation act is one the UTD room
 * already offers from the same menu, gated the same way the menu gates it.
 * Publishing needs a seat: the host's seat is seat 0, taken through
 * rooms/up-microphone like everyone else — owning the room alone grants no
 * microphone here, exactly as the kit seats the host before he is heard.
 */
class AgoraRoomController extends Controller
{
    private const POWERS = [
        'remove_from_mic', 'mute_users', 'lock_seats', 'kick_from_room',
        'ban_users', 'music', 'manage_requests', 'manage_chat',
        'invite_to_mic', 'background',
    ];

    public function token(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        if ($roomId <= 0) {
            return Common::apiResponse(false, 'room_id is required', null, 422);
        }
        $appId = (string) config('agora.app_id', '');
        $certificate = (string) config('agora.app_certificate', '');
        if ($appId === '' || $certificate === '') {
            return Common::apiResponse(false, 'Agora is not configured on this server', ['code' => 'agora_not_configured'], 503);
        }
        $room = $this->room($roomId);
        if (!$room) {
            return Common::apiResponse(false, 'room does not exist', null, 404);
        }
        $userId = (int) $request->user()->id;
        if ($this->isBlacklisted($roomId, $userId)) {
            return Common::apiResponse(false, 'banned', ['code' => 'banned'], 403);
        }
        $seat = $this->seatOf($roomId, $userId);
        $publisher = $seat !== null && (int) $seat->status !== -2;
        $ttl = (int) config('agora.token_ttl', 3600);
        $token = AgoraRtcToken::build($appId, $certificate, (string) $roomId, $userId, $publisher, $ttl);
        if ($token === '') {
            return Common::apiResponse(false, 'Agora keys are invalid', ['code' => 'agora_keys_invalid'], 503);
        }

        return Common::apiResponse(true, '', [
            'app_id' => $appId,
            'token' => $token,
            'channel' => (string) $roomId,
            'uid' => $userId,
            'role' => $publisher ? 'publisher' : 'audience',
            'room_role' => $this->roleOf($room, $userId),
            'expires_in' => $ttl,
        ]);
    }

    public function state(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        if ($roomId <= 0) {
            return Common::apiResponse(false, 'room_id is required', null, 422);
        }
        $room = $this->room($roomId);
        if (!$room) {
            return Common::apiResponse(false, 'room does not exist', null, 404);
        }
        $userId = (int) $request->user()->id;
        if ($this->isBlacklisted($roomId, $userId)) {
            return Common::apiResponse(false, 'banned', ['code' => 'banned'], 403);
        }
        $this->touchPresence($roomId, $userId);

        return Common::apiResponse(true, '', [
            'seats' => $this->seats($roomId),
            'visitors' => $this->visitors($roomId),
            'admins' => $this->adminIds($roomId),
            'mode' => isset($room->mode) ? (string) $room->mode : null,
            'comments_closed' => $this->commentsClosed($room),
            'me' => [
                'role' => $this->roleOf($room, $userId),
                'permissions' => $this->powersOf($room, $userId),
                'chat_muted' => $this->isChatMuted($roomId, $userId),
            ],
        ]);
    }

    /**
     * One moderation act, the same acts the UTD room's menus offer:
     * lock_seat / unlock_seat / mute_seat / unmute_seat (by position),
     * remove_from_mic / kick / ban / unban / chat_mute / chat_unmute /
     * invite (by user). An act with no UTD counterpart is refused.
     */
    public function moderate(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        $action = (string) $request->input('action');
        $room = $roomId > 0 ? $this->room($roomId) : null;
        if (!$room) {
            return Common::apiResponse(false, 'room does not exist', null, 404);
        }
        $actorId = (int) $request->user()->id;
        $targetId = (int) $request->input('user_id');
        $position = $request->input('position');
        $position = $position === null ? null : (int) $position;

        $seatActions = ['lock_seat', 'unlock_seat', 'mute_seat', 'unmute_seat'];
        // Exactly the acts the room's UTD menus offer — no ban option (the
        // menu removed it; only the timed kick and the banned list's unban
        // remain) and no per-user chat mute (no such option in the app).
        $userActions = ['remove_from_mic', 'kick', 'unban', 'invite'];
        if (!in_array($action, [...$seatActions, ...$userActions, 'clear_chat'], true)) {
            return Common::apiResponse(false, 'unknown action', null, 422);
        }
        if (in_array($action, $seatActions, true) && $position === null) {
            return Common::apiResponse(false, 'position is required', null, 422);
        }
        if (in_array($action, $userActions, true) && $targetId <= 0) {
            return Common::apiResponse(false, 'user_id is required', null, 422);
        }
        if ($targetId > 0 && ($targetId === $actorId || $targetId === (int) ($room->owner_id ?? 0))) {
            return Common::apiResponse(false, 'you do not have permission', null, 403);
        }
        $this->moderatePosition = $position;
        if (!$this->mayModerate($room, $actorId, $action, $targetId)) {
            return Common::apiResponse(false, 'you do not have permission', null, 403);
        }

        switch ($action) {
            case 'lock_seat':
                $this->setSeatStatus($roomId, $position, -1, true);
                break;
            case 'unlock_seat':
                $this->setSeatStatus($roomId, $position, 0, false);
                break;
            case 'mute_seat':
                $this->setSeatStatus($roomId, $position, -2, false);
                break;
            case 'unmute_seat':
                $this->setSeatStatus($roomId, $position, 0, false);
                break;
            case 'remove_from_mic':
                $this->removeFromMic($roomId, $targetId);
                break;
            case 'kick':
                $minutes = (int) $request->input('duration_minutes', 0);
                if (!in_array($minutes, [1, 3, 10, 30, 60, 1440], true)) {
                    return Common::apiResponse(false, 'duration is required', null, 422);
                }
                $this->removeFromMic($roomId, $targetId);
                $this->addBlacklist($roomId, $targetId, $actorId, $minutes * 60);
                $this->dropPresence($roomId, $targetId);
                break;
            case 'unban':
                $this->liftBlacklist($roomId, $targetId);
                break;
            case 'invite':
                // Invitation only: the invited user takes the seat himself.
                break;
            case 'clear_chat':
                // The server's own removeChat frame, as on the UTD layer:
                // a member's copy is never obeyed, this one is.
                $this->broadcast($roomId, [
                    'kind' => 'data',
                    'server' => true,
                    'sender_id' => (string) $actorId,
                    'target_user_id' => null,
                    'frame' => ['messageContent' => ['message' => 'removeChat']],
                ]);
                break;
        }

        $this->broadcast($roomId, [
            'kind' => 'moderation',
            'action' => $action,
            'actor_id' => (string) $actorId,
            'user_id' => $targetId > 0 ? (string) $targetId : null,
            'position' => $position,
            'duration_minutes' => $action === 'kick' ? (int) $request->input('duration_minutes') : null,
        ]);

        return Common::apiResponse(true, '', ['action' => $action]);
    }

    public function bans(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        $room = $roomId > 0 ? $this->room($roomId) : null;
        if (!$room) {
            return Common::apiResponse(false, 'room does not exist', null, 404);
        }
        $actorId = (int) $request->user()->id;
        if (!$this->isOwner($room, $actorId) && !$this->adminCan($roomId, $actorId, 'ban_users')) {
            return Common::apiResponse(false, 'you do not have permission', null, 403);
        }
        if (!Schema::hasTable('room_blacklist')) {
            return Common::apiResponse(true, '', ['bans' => []]);
        }
        $rows = DB::table('room_blacklist')
            ->leftJoin('users', 'users.id', '=', 'room_blacklist.user_id')
            ->where('room_blacklist.room_id', $roomId)
            ->where('room_blacklist.is_active', true)
            ->where(function ($q) {
                $q->whereNull('room_blacklist.expires_at')
                    ->orWhere('room_blacklist.expires_at', '>', now());
            })
            ->orderByDesc('room_blacklist.banned_at')
            ->get([
                'room_blacklist.user_id',
                'room_blacklist.expires_at',
                'room_blacklist.banned_at',
                'users.name as user_name',
                Schema::hasColumn('users', 'image') ? 'users.image as user_image' : DB::raw('NULL as user_image'),
            ])
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'user_name' => $row->user_name,
                'user_image' => $row->user_image,
                'expires_at' => $row->expires_at,
                'banned_at' => $row->banned_at,
            ])
            ->all();

        return Common::apiResponse(true, '', ['bans' => $rows]);
    }

    public function message(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        $text = trim((string) $request->input('text', ''));
        $room = $roomId > 0 ? $this->room($roomId) : null;
        if (!$room || $text === '') {
            $this->traceChat($roomId, (int) ($request->user()?->id ?? 0), 'invalid_room_or_text', (string) $request->input('message_id', ''));
            return Common::apiResponse(false, 'room_id and text are required', null, 422);
        }
        $user = $request->user();
        $userId = (int) $user->id;
        if ($this->isBlacklisted($roomId, $userId)) {
            $this->traceChat($roomId, $userId, 'banned', (string) $request->input('message_id', ''));
            return Common::apiResponse(false, 'banned', ['code' => 'banned'], 403);
        }
        if ($this->isChatMuted($roomId, $userId)) {
            $this->traceChat($roomId, $userId, 'chat_muted', (string) $request->input('message_id', ''));
            return Common::apiResponse(false, 'chat_muted', ['code' => 'chat_muted'], 403);
        }
        if ($this->commentsClosed($room) && $this->roleOf($room, $userId) === 'audience') {
            $this->traceChat($roomId, $userId, 'comments_closed', (string) $request->input('message_id', ''));
            return Common::apiResponse(false, 'comments_closed', ['code' => 'comments_closed'], 403);
        }
        $userData = $request->input('user_data');
        $userData = is_array($userData) ? $userData : [];
        // The bubble the sender actually wears now, from the same chat_decor
        // payload the gift chat line reads: the client's copy can be stale
        // after equipping one, and the bubble must arrive right for everyone.
        // No mall registered = no keys = the client's values stand; a decor
        // failure never takes the message down with it.
        try {
            $worn = UserPayload::value($user, 'chat_decor', $user, []);
            if (is_array($worn) && array_key_exists('bu', $worn)) {
                $userData['bu'] = (string) ($worn['bu'] ?? '');
                $userData['buId'] = (string) ($worn['buId'] ?? '');
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $payload = [
            'kind' => 'chat',
            'sender_id' => (string) $userId,
            'sender_name' => (string) ($user->name ?? $userId),
            'text' => $text,
            'user_data' => $userData,
            'message_id' => (string) $request->input('message_id', ''),
            'timestamp' => now()->getTimestampMs(),
        ];
        $this->broadcast($roomId, $payload);
        $this->traceChat($roomId, $userId, 'accepted', $payload['message_id']);

        return Common::apiResponse(true, '', ['message_id' => $payload['message_id']]);
    }

    public function data(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        $frame = $request->input('frame');
        $room = $roomId > 0 ? $this->room($roomId) : null;
        if (!$room || !is_array($frame)) {
            return Common::apiResponse(false, 'room_id and frame are required', null, 422);
        }
        $userId = (int) $request->user()->id;
        if ($this->isBlacklisted($roomId, $userId)) {
            return Common::apiResponse(false, 'banned', ['code' => 'banned'], 403);
        }
        // A member's gift/banner frame is a forgery, exactly as on the UTD
        // layer: those frames are the server's alone (paid sends broadcast
        // them from the gift event), and the engine's reserved `_` frames
        // are never a member's either.
        $type = $frame['messageContent']['message'] ?? $frame['message'] ?? null;
        if (is_string($type) && ($type === 'showGifts' || $type === 'showBanner' || str_starts_with($type, '_'))) {
            return Common::apiResponse(false, 'reserved_frame', ['code' => 'reserved_frame'], 403);
        }
        if (($frame['trace'] ?? null) === 'room_chat_client') {
            $this->traceChat($roomId, $userId, 'client:' . (string) ($frame['stage'] ?? ''), '');
            return Common::apiResponse(true, '', []);
        }
        $target = $request->input('target_user_id');
        $this->broadcast($roomId, [
            'kind' => 'data',
            'sender_id' => (string) $userId,
            'target_user_id' => $target === null ? null : (string) $target,
            'frame' => $frame,
        ]);

        return Common::apiResponse(true, '', []);
    }

    /** Leaving the room: my seat row and presence go with me, as they did
     *  when the kit's engine left — no ghost seat left taken. */
    public function leave(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        if ($roomId <= 0 || !$this->room($roomId)) {
            return Common::apiResponse(false, 'room_id is required', null, 422);
        }
        $userId = (int) $request->user()->id;
        $this->removeFromMic($roomId, $userId);
        $this->dropPresence($roomId, $userId);

        return Common::apiResponse(true, '', []);
    }

    private function room(int $roomId)
    {
        // The signed module's owner column is rooms.uid (owner() belongsTo
        // on uid); there is no maintained owner_id, so reading it made
        // every owner an audience with no powers in this layer.
        $columns = ['id', 'uid as owner_id'];
        // The module's lock-comments column is is_comment_closed
        // (singular, its migration and EnterRoomCollection agree);
        // is_comments_closed never existed, so the guard below never
        // selected it and a locked room read as open here.
        foreach (['mode', 'writing_disabled', 'is_comment_closed', 'is_comments_closed'] as $column) {
            if (Schema::hasColumn('rooms', $column)) {
                $columns[] = $column;
            }
        }

        return DB::table('rooms')->where('id', $roomId)->first($columns);
    }

    private function isOwner($room, int $userId): bool
    {
        return isset($room->owner_id) && (int) $room->owner_id === $userId;
    }

    private function roleOf($room, int $userId): string
    {
        if ($this->isOwner($room, $userId)) {
            return 'host';
        }

        return in_array($userId, $this->adminIds((int) $room->id), true) ? 'admin' : 'audience';
    }

    /** @return list<int> */
    private function adminIds(int $roomId): array
    {
        if (!Schema::hasTable('room_administrators')) {
            return [];
        }

        return DB::table('room_administrators')
            ->where('room_id', $roomId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return list<string> */
    private function powersOf($room, int $userId): array
    {
        if ($this->isOwner($room, $userId)) {
            return self::POWERS;
        }
        if (!Schema::hasTable('room_administrators')) {
            return [];
        }
        $row = DB::table('room_administrators')
            ->where('room_id', (int) $room->id)
            ->where('user_id', $userId)
            ->first(Schema::hasColumn('room_administrators', 'permissions') ? ['permissions'] : ['id']);
        if (!$row) {
            return [];
        }
        $stored = $row->permissions ?? null;
        if ($stored === null) {
            return self::POWERS;
        }
        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;

        return is_array($decoded)
            ? array_values(array_intersect(self::POWERS, array_map('strval', $decoded)))
            : [];
    }

    private function adminCan(int $roomId, int $userId, string $power): bool
    {
        $room = $this->room($roomId);

        return $room !== null && in_array($power, $this->powersOf($room, $userId), true);
    }

    private ?int $moderatePosition = null;

    private function seatHolderAt(int $roomId, ?int $position): ?int
    {
        if ($position === null || !Schema::hasTable('room_microphones')) {
            return null;
        }
        $row = DB::table('room_microphones')
            ->where('room_id', $roomId)
            ->where('position', $position)
            ->first(['user_id']);

        return $row !== null && $row->user_id !== null ? (int) $row->user_id : null;
    }

    private function mayModerate($room, int $actorId, string $action, int $targetId): bool
    {
        if ($this->isOwner($room, $actorId)) {
            return true;
        }
        $admins = $this->adminIds((int) $room->id);
        if (!in_array($actorId, $admins, true)) {
            return false;
        }
        switch ($action) {
            case 'lock_seat':
            case 'unlock_seat':
                // the seat sheet offers lock/unlock to the owner and any admin
                return true;
            case 'mute_seat':
            case 'unmute_seat':
                // the profile menu: an admin mutes only a non-admin, never the owner
                $holder = $this->seatHolderAt((int) $room->id, $this->moderatePosition);
                return $holder !== null
                    && $holder !== (int) ($room->owner_id ?? 0)
                    && !in_array($holder, $admins, true);
            case 'invite':
                return $this->adminCan((int) $room->id, $actorId, 'invite_to_mic');
            case 'unban':
                return $this->adminCan((int) $room->id, $actorId, 'ban_users');
            case 'clear_chat':
                return $this->adminCan((int) $room->id, $actorId, 'manage_chat');
            default:
                return !in_array($targetId, $admins, true);
        }
    }

    private function seatOf(int $roomId, int $userId)
    {
        if (!Schema::hasTable('room_microphones')) {
            return null;
        }

        return DB::table('room_microphones')
            ->where('room_id', $roomId)
            ->where('user_id', $userId)
            ->first(['position', 'status']);
    }

    private function seats(int $roomId): array
    {
        if (!Schema::hasTable('room_microphones')) {
            return [];
        }

        return DB::table('room_microphones')
            ->leftJoin('users', 'users.id', '=', 'room_microphones.user_id')
            ->where('room_microphones.room_id', $roomId)
            ->orderBy('room_microphones.position')
            ->get([
                'room_microphones.position',
                'room_microphones.user_id',
                'room_microphones.status',
                'users.name as user_name',
                Schema::hasColumn('users', 'image') ? 'users.image as user_image' : DB::raw('NULL as user_image'),
            ])
            ->map(fn ($row) => [
                'position' => (int) $row->position,
                'user_id' => $row->user_id ? (int) $row->user_id : null,
                'locked' => (int) $row->status === -1,
                'muted' => (int) $row->status === -2,
                'user_name' => $row->user_name,
                'user_image' => $row->user_image,
            ])
            ->all();
    }

    private function setSeatStatus(int $roomId, int $position, int $status, bool $clearHolder): void
    {
        if (!Schema::hasTable('room_microphones')) {
            return;
        }
        $exists = DB::table('room_microphones')
            ->where('room_id', $roomId)
            ->where('position', $position)
            ->exists();
        if (!$exists) {
            DB::table('room_microphones')->insert([
                'room_id' => $roomId,
                'user_id' => null,
                'position' => $position,
                'status' => (string) $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }
        $update = ['status' => (string) $status, 'updated_at' => now()];
        if ($clearHolder) {
            $update['user_id'] = null;
        }
        DB::table('room_microphones')
            ->where('room_id', $roomId)
            ->where('position', $position)
            ->update($update);
    }

    private function removeFromMic(int $roomId, int $userId): void
    {
        if (!Schema::hasTable('room_microphones')) {
            return;
        }
        DB::table('room_microphones')
            ->where('room_id', $roomId)
            ->where('user_id', $userId)
            ->update(['user_id' => null, 'status' => '0', 'updated_at' => now()]);
    }

    private function isBlacklisted(int $roomId, int $userId): bool
    {
        if (!Schema::hasTable('room_blacklist')) {
            return false;
        }

        return DB::table('room_blacklist')
            ->where('room_id', $roomId)
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    private function addBlacklist(int $roomId, int $userId, int $actorId, ?int $durationSeconds): void
    {
        if (!Schema::hasTable('room_blacklist')) {
            return;
        }
        $expiresAt = $durationSeconds ? now()->addSeconds($durationSeconds) : null;
        if ($expiresAt !== null) {
            $standing = DB::table('room_blacklist')
                ->where('room_id', $roomId)
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->get(['expires_at']);
            foreach ($standing as $row) {
                if ($row->expires_at === null || $row->expires_at >= $expiresAt->toDateTimeString()) {
                    return;
                }
            }
        }
        DB::table('room_blacklist')
            ->where('room_id', $roomId)
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->update(['is_active' => false]);
        DB::table('room_blacklist')->insert([
            'room_id' => $roomId,
            'user_id' => $userId,
            'banned_by' => $actorId,
            'banned_at' => now(),
            'duration_seconds' => $durationSeconds,
            'expires_at' => $expiresAt,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function liftBlacklist(int $roomId, int $userId): void
    {
        if (!Schema::hasTable('room_blacklist')) {
            return;
        }
        DB::table('room_blacklist')
            ->where('room_id', $roomId)
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->update(['is_active' => false]);
    }

    private function ensureChatMuteTable(): void
    {
        if (Schema::hasTable('agora_room_chat_mutes')) {
            return;
        }
        Schema::create('agora_room_chat_mutes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('muted_by')->nullable();
            $table->timestamps();
            $table->unique(['room_id', 'user_id']);
        });
    }

    private function isChatMuted(int $roomId, int $userId): bool
    {
        return Schema::hasTable('agora_room_chat_mutes')
            && DB::table('agora_room_chat_mutes')
                ->where('room_id', $roomId)
                ->where('user_id', $userId)
                ->exists();
    }

    private function setChatMuted(int $roomId, int $userId, bool $muted, int $actorId): void
    {
        $this->ensureChatMuteTable();
        if ($muted) {
            DB::table('agora_room_chat_mutes')->updateOrInsert(
                ['room_id' => $roomId, 'user_id' => $userId],
                ['muted_by' => $actorId, 'updated_at' => now(), 'created_at' => now()]
            );
        } else {
            DB::table('agora_room_chat_mutes')
                ->where('room_id', $roomId)
                ->where('user_id', $userId)
                ->delete();
        }
    }

    private function commentsClosed($room): bool
    {
        return !empty($room->is_comment_closed)
            || !empty($room->is_comments_closed)
            || !empty($room->writing_disabled);
    }

    private function ensurePresenceTable(): void
    {
        if (Schema::hasTable('agora_room_presence')) {
            return;
        }
        Schema::create('agora_room_presence', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('last_seen_at')->nullable();
            $table->unique(['room_id', 'user_id']);
        });
    }

    private function touchPresence(int $roomId, int $userId): void
    {
        $this->ensurePresenceTable();
        DB::table('agora_room_presence')->updateOrInsert(
            ['room_id' => $roomId, 'user_id' => $userId],
            ['last_seen_at' => now()]
        );
    }

    private function dropPresence(int $roomId, int $userId): void
    {
        if (!Schema::hasTable('agora_room_presence')) {
            return;
        }
        DB::table('agora_room_presence')
            ->where('room_id', $roomId)
            ->where('user_id', $userId)
            ->delete();
    }

    private function visitors(int $roomId): array
    {
        if (!Schema::hasTable('agora_room_presence')) {
            return [];
        }

        return DB::table('agora_room_presence')
            ->leftJoin('users', 'users.id', '=', 'agora_room_presence.user_id')
            ->where('agora_room_presence.room_id', $roomId)
            ->where('agora_room_presence.last_seen_at', '>', now()->subSeconds(20))
            ->orderBy('agora_room_presence.last_seen_at')
            ->get([
                'agora_room_presence.user_id',
                'users.name as user_name',
                Schema::hasColumn('users', 'image') ? 'users.image as user_image' : DB::raw('NULL as user_image'),
            ])
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'user_name' => $row->user_name,
                'user_image' => $row->user_image,
            ])
            ->all();
    }

    /// Room-chat send trace (temporary, read at ?diag=9): the last twenty
    /// agora/message outcomes, so a line that vanishes on the sender's
    /// screen can be told apart — never arrived, refused with a code, or
    /// accepted and broadcast. No message text is kept.
    private function traceChat(int $roomId, int $userId, string $outcome, string $messageId): void
    {
        try {
            if (!Schema::hasTable('settings')) {
                return;
            }
            $rows = json_decode((string) DB::table('settings')->where('key', 'agora_chat_trace')->value('value'), true);
            $rows = is_array($rows) ? $rows : [];
            $rows[] = [
                'at' => now()->toIso8601String(),
                'room_id' => $roomId,
                'user_id' => $userId,
                'outcome' => $outcome,
                'message_id' => $messageId,
            ];
            DB::table('settings')->updateOrInsert(
                ['key' => 'agora_chat_trace'],
                ['value' => json_encode(array_slice($rows, -20))]
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function broadcast(int $roomId, array $payload): void
    {
        try {
            AgoraRoomEvent::dispatch($roomId, $payload);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
