<?php

declare(strict_types=1);

namespace Modules\Live\Http\Controllers\Api;

use App\Helpers\Common;
use Modules\RoomData\Support\RoomData;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Live\Models\LiveStream;
use Modules\Live\Models\LiveStreamAdmin;

/**
 * The stream's admins: GET (anyone signed in), POST / PATCH / DELETE (the stream's owner only), keyed by `stream_id`, on the
 * feature's own table `f_live__stream_admins`. Every change tells the stream's viewers with an `updateAdmins` command, as before.
 */
class StreamAdminsController extends Controller
{
    private const DEFAULT_MAX = 4;

    public function index(Request $request, int $streamId)
    {
        $stream = LiveStream::query()->find($streamId);
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }

        return Common::apiResponse(true, '', $this->list($stream->id), 200);
    }

    public function store(Request $request, int $streamId)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'permissions' => ['nullable', 'array', 'max:20'],
            'permissions.*' => ['string', 'max:64', 'regex:/^[a-z0-9_.-]+$/'],
        ]);

        $denied = $this->ownerOnly($request, $streamId, $stream);
        if ($denied !== null) {
            return $denied;
        }

        $adminId = (int) $data['user_id'];
        if ($adminId === (int) $stream->owner_id || ! User::query()->whereKey($adminId)->exists()) {
            return Common::apiResponse(false, __('invalid data'), null, 422);
        }

        $max = max(1, (int) (Common::getConfig('max_room_admin') ?? self::DEFAULT_MAX));
        $outcome = DB::transaction(function () use ($stream, $adminId, $data, $request, $max) {
            // the stream row first: two parallel adds queue here, so the cap holds
            LiveStream::query()->whereKey($stream->id)->lockForUpdate()->value('id');

            if (LiveStreamAdmin::query()->where('stream_id', $stream->id)->where('user_id', $adminId)->exists()) {
                return 'exists';
            }
            if (LiveStreamAdmin::query()->where('stream_id', $stream->id)->count() >= $max) {
                return 'full';
            }

            LiveStreamAdmin::query()->create([
                'stream_id' => $stream->id,
                'user_id' => $adminId,
                'permissions' => isset($data['permissions']) ? array_values($data['permissions']) : null,
                'assigned_by' => (int) $request->user()->id,
                'assigned_at' => now(),
            ]);

            return 'added';
        }, attempts: 3);

        if ($outcome === 'exists') {
            return Common::apiResponse(false, __('This user is already an administrator.'), null, 409);
        }
        if ($outcome === 'full') {
            return Common::apiResponse(false, __('The administrators list is full.'), null, 422);
        }

        $this->announce($stream);

        return Common::apiResponse(true, '', $this->list($stream->id), 200);
    }

    public function update(Request $request, int $streamId, int $userId)
    {
        $data = $request->validate([
            'permissions' => ['nullable', 'array', 'max:20'],
            'permissions.*' => ['string', 'max:64', 'regex:/^[a-z0-9_.-]+$/'],
        ]);

        $denied = $this->ownerOnly($request, $streamId, $stream);
        if ($denied !== null) {
            return $denied;
        }

        $admin = LiveStreamAdmin::query()->where('stream_id', $stream->id)->where('user_id', $userId)->first();
        if ($admin === null) {
            return Common::apiResponse(false, __('Not an administrator.'), null, 404);
        }

        $permissions = isset($data['permissions']) ? array_values($data['permissions']) : null;
        $admin->update(['permissions' => $permissions]);
        $this->announce($stream);

        return Common::apiResponse(true, '', ['permissions' => $permissions], 200);
    }

    public function destroy(Request $request, int $streamId, int $userId)
    {
        $denied = $this->ownerOnly($request, $streamId, $stream);
        if ($denied !== null) {
            return $denied;
        }

        $removed = LiveStreamAdmin::query()->where('stream_id', $stream->id)->where('user_id', $userId)->delete();
        if ($removed === 0) {
            return Common::apiResponse(false, __('Not an administrator.'), null, 404);
        }

        $this->announce($stream);

        return Common::apiResponse(true, '', $this->list($stream->id), 200);
    }

    /** Loads the stream into $stream; returns the refusal when it is missing or the caller is not its owner. */
    private function ownerOnly(Request $request, int $streamId, ?LiveStream &$stream)
    {
        $stream = LiveStream::query()->find($streamId);
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }
        if ((int) $stream->owner_id !== (int) $request->user()->id) {
            return Common::apiResponse(false, __('you do not have permission'), null, 403);
        }

        return null;
    }

    /** @return list<array{id:int,uid:mixed,name:string,avatar:string,permissions:?array}> */
    private function list(int $streamId): array
    {
        return LiveStreamAdmin::query()
            ->where('stream_id', $streamId)
            ->with('user.profile:id,user_id,avatar')
            ->orderBy('id')
            ->get()
            ->map(fn (LiveStreamAdmin $a) => [
                'id' => (int) $a->user_id,
                'uid' => $a->user?->uid,
                'name' => \App\Support\Identity\UserName::orFallback($a->user?->name, $a->user?->uid),
                'avatar' => (string) (\App\Support\Avatar::of($a->user) ?? ''),
                'permissions' => $a->permissions,
            ])
            ->all();
    }

    private function announce(LiveStream $stream): void
    {
        $rows = LiveStreamAdmin::query()->where('stream_id', $stream->id)->orderBy('id')->get(['user_id', 'permissions']);

        RoomData::sendToStream('SendCustomCommand', $stream->id, (int) $stream->owner_id, json_encode([
            'messageContent' => [
                'message' => 'updateAdmins',
                'admins' => $rows->pluck('user_id')->values()->all(),
                'admin_permissions' => $rows->mapWithKeys(fn ($r) => [(string) $r->user_id => $r->permissions])->all(),
            ],
        ]));
    }
}
