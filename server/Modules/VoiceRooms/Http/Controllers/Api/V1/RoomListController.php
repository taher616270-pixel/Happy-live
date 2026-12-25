<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\RoomBoom\Transformers\RoomBoomResource;
use Modules\VoiceRooms\Domain\Services\RoomReads;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource;
use Modules\VoiceRooms\Http\Resources\RoomCountriesResource;

/**
 * The room lists and reads: the home list, my rooms, a person's room, the country list, one room and its extra data.
 */
class RoomListController extends Controller
{
    protected $reads;

    public function __construct(RoomReads $reads)
    {
        $this->reads = $reads;
    }

    /**
     * The boom add-on's presenter, or null when that add-on is not installed: the rooms need only their own requires, so a list must not die with a
     * missing class. Resolved on use, never in the constructor.
     */
    private function boom(): ?object
    {
        if (! (\Nwidart\Modules\Facades\Module::has('RoomBoom') && \Nwidart\Modules\Facades\Module::isEnabled('RoomBoom'))) {
            return null;
        }
        $class = '\\Modules\\RoomBoom\\Domain\\Services\\RoomBoomPresenter';

        return class_exists($class) ? app($class) : null;
    }

    private function openBoomFor(Room $room): ?object
    {
        return $this->boom()?->openBoomForRoom($room);
    }

    /** The owner's picked room medals: the boom presenter answers when it is there, the medals feature itself otherwise (a base without it: nothing to show). */
    private function achievementLevels(int $ownerId)
    {
        if ($presenter = $this->boom()) {
            return $presenter->achievementLevels($ownerId);
        }
        $owner = \App\Models\User::find($ownerId);
        if (! $owner || ! \App\Support\UserExtensions::hasMethod('pickedRoomMedals')) {
            return collect();
        }

        return \App\Support\UserExtensions::call($owner, 'pickedRoomMedals', []);
    }

    public function index(Request $request)
    {
        $audioRoom = Common::getSettingValue('audio_room') ?? 1;
        // if ($request->has('room_type')  && $request->room_type == 'audio' && !$audioRoom) {
        //     return Common::apiResponse(false, 'Room type not matched', null, 400);
        // }
        if (!$audioRoom) return Common::apiResponse(false, 'Audio rooms are disabled', null, 400);

        // Per-request default background is identical for every caller and changes
        // rarely; cache it instead of hitting the DB on this hottest endpoint.
        \Modules\VoiceRooms\Support\DefaultRoomBackground::apply();

        $userId = Auth::id();

        // Filters whose result set depends on the authenticated viewer (their
        // entered rooms / follows / friends / location). These can never share a
        // cache entry across viewers and stay on the legacy per-user key.
        $perUserFilters = ['boss', 'interested', 'following', 'friends', 'nearby'];
        $sharedEligible = !in_array($request->filter, $perUserFilters, true);

        // Shared cache path: the heavy room list is identical for every viewer on
        // the shared-eligible filters, so we cache it ONCE (no userId in the key)
        // and overlay the single genuinely per-viewer field (is_lucky_box) per
        // request on a deep clone of the cached array. A feature flag instantly
        // reverts to the legacy per-user key without a redeploy.
        if ($sharedEligible && config('rooms.shared_cache_enabled')) {
            return response()->json(
                $this->filterBannedRooms($this->sharedRoomIndex($request, $userId), $userId),
                200
            );
        }

        // Legacy per-user path (per-user filters, or flag off). The key includes
        // every input that changes the result so distinct callers/pages never
        // collide. We cache the rendered array (not the paginator/resources) so
        // the JSON shape stays byte-identical to the uncached path.
        $cacheKey = 'rooms:idx:' . $userId . ':' . md5(json_encode([
            $request->room_type,
            $request->filter,
            $request->country_id,
            (int) ($request->page ?? 1),
        ]));

        $payload = \Illuminate\Support\Facades\Cache::remember($cacheKey, 20, function () use ($request) {
            $rooms = $this->reads->getAllRooms($request);
            return Common::apiResponse(true, '', RoomResource::collection($rooms), 200)->getData(true);
        });

        return response()->json($this->filterBannedRooms($payload, $userId), 200);
    }

    /**
     * Shared room-list cache for the heavy, viewer-independent filters.
     *
     * The serialized payload is cached ONCE for all viewers under a key that
     * excludes the userId. The only genuinely per-viewer field, is_lucky_box
     * (whether THIS viewer still has an unpicked active box in the room), is
     * recomputed cheaply and overlaid per request on a DEEP CLONE of the cached
     * array — the cached structure itself is never mutated. A Cache::lock + TTL
     * jitter prevents a hot-key expiry from stampeding the DB.
     */
    private function sharedRoomIndex(Request $request, $userId): array
    {
        $page = (int) ($request->page ?? 1);
        $sharedKey = 'rooms:idx:v2:' . md5(json_encode([
            $request->room_type,
            $request->filter,
            $request->country_id,
            $page,
        ]));
        $lockKey = $sharedKey . ':lock';

        $payload = \Illuminate\Support\Facades\Cache::get($sharedKey);

        if ($payload === null) {
            // Single-flight rebuild: only one worker queries the DB on a cold
            // key; the rest block briefly for the result rather than stampeding.
            $lock = \Illuminate\Support\Facades\Cache::lock($lockKey, 10);
            try {
                if ($lock->get()) {
                    $payload = \Illuminate\Support\Facades\Cache::get($sharedKey)
                        ?? $this->buildSharedRoomPayload($request, $sharedKey);
                } else {
                    $lock->block(5, function () use (&$payload, $sharedKey, $request) {
                        $payload = \Illuminate\Support\Facades\Cache::get($sharedKey)
                            ?? $this->buildSharedRoomPayload($request, $sharedKey);
                    });
                }
            } finally {
                optional($lock)->release();
            }
        }

        // Deep clone before stamping so the shared cached array is never mutated
        // (json round-trip is the cheapest faithful deep copy of this nested
        // array-of-arrays and matches the serialized shape exactly).
        $payload = json_decode(json_encode($payload), true);

        return $this->overlayLuckyBox($payload, $userId);
    }

    /**
     * Build + cache the shared (viewer-independent) room-list payload. In this
     * path is_lucky_box carries a room-level "room HAS an active box" value;
     * overlayLuckyBox() corrects it to the per-viewer truth on read.
     */
    private function buildSharedRoomPayload(Request $request, string $sharedKey): array
    {
        $rooms = $this->reads->getAllRooms($request, true);
        $payload = Common::apiResponse(true, '', RoomResource::collection($rooms), 200)->getData(true);

        // TTL jitter so sibling keys (and replicas) don't all expire on the same
        // tick and re-stampede the DB at once.
        \Illuminate\Support\Facades\Cache::put($sharedKey, $payload, 20 + random_int(0, 10));

        return $payload;
    }

    /**
     * Overlay the per-viewer is_lucky_box flag on a (already-cloned) payload.
     * is_lucky_box is true when the room has an active, unexhausted box that
     * THIS viewer has not yet picked from — mirroring the legacy
     * withLuckyBoxFlag scope semantics exactly.
     */
    private function overlayLuckyBox(array $payload, $userId): array
    {
        if (empty($payload['data']) || !is_array($payload['data'])) {
            return $payload;
        }

        $roomIds = [];
        foreach ($payload['data'] as $room) {
            if (isset($room['id'])) {
                $roomIds[] = $room['id'];
            }
        }
        if (empty($roomIds)) {
            return $payload;
        }

        // One query: room_ids on this page that have an active box this viewer
        // has NOT picked from. Everything else is false.
        $luckyRoomIds = collect(app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->roomsWithBoxFor($roomIds, $userId))->flip();

        foreach ($payload['data'] as &$room) {
            if (isset($room['id'])) {
                $room['is_lucky_box'] = $luckyRoomIds->has($room['id']);
            }
        }
        unset($room);

        return $payload;
    }

    /**
     * Drop rooms the viewer is PERMANENTLY banned from out of the home list.
     * Per-viewer overlay on an already-cloned payload (never mutates the shared
     * cache). Only permanent bans hide the room — a timed kick keeps the room
     * visible (the viewer is just blocked at enter_room until it expires). The
     * banned set per viewer is tiny, so this adds one indexed query bounded to
     * the room_ids already on the page.
     */
    private function filterBannedRooms(array $payload, $userId): array
    {
        if (!$userId || empty($payload['data']) || !is_array($payload['data'])) {
            return $payload;
        }

        $roomIds = [];
        foreach ($payload['data'] as $room) {
            if (isset($room['id'])) $roomIds[] = $room['id'];
        }
        if (empty($roomIds)) return $payload;

        $bannedRoomIds = \Modules\VoiceRooms\Entities\RoomBlacklist::whereIn('room_id', $roomIds)
            ->where('user_id', $userId)
            ->whereNull('expires_at') // permanent only
            ->where('is_active', true)
            ->pluck('room_id')
            ->flip();

        if ($bannedRoomIds->isEmpty()) return $payload;

        $payload['data'] = array_values(array_filter(
            $payload['data'],
            fn($room) => !isset($room['id']) || !$bannedRoomIds->has($room['id'])
        ));

        return $payload;
    }

    public function mine(Request $request)
    {
        $user_id = request('user_id') ?? Auth::user()->id;
        \Modules\VoiceRooms\Support\DefaultRoomBackground::apply();
        $rooms = $this->reads->getAllMine($request, $user_id);
        return Common::apiResponse(true, '', $rooms, 200);
    }

    public function userRoom($id, Request $request)
    {

        \Modules\VoiceRooms\Support\DefaultRoomBackground::apply();
        $rooms = $this->reads->getUserRooms($request, $id);
        return Common::apiResponse(true, '', $rooms, 200);
    }

    public function userRooms()
    {
        $user = \Auth::user();
        $room = $this->reads->userRooms($user->id);
        if ($room != null) {
            $room = new RoomResource($room);
        }
        return Common::apiResponse(true, '', $room, 200);
    }

    public function room_countries()
    {
        $data = $this->reads->index2(request()->boolean('with_rooms'));
        return RoomCountriesResource::collection($data);
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(Request $request, $id)
    {
        $request['show'] = true;
        // Heavy eager-load is isolated to this room-detail path only.
        $room = $this->reads->findRoomForShow($id);
        if (!$room) {
            return Common::apiResponse(0, 'not found', null, 404);
        }
        return Common::apiResponse(true, '', new RoomResource($room), 200);
    }

    public function extraRoomData($owner_id): JsonResponse
    {
        $room = $this->reads->findAudioRoomUser($owner_id);
        if (!$room) return Common::apiResponse(false, 'No Room Founded');

        $openBoom = $this->openBoomFor($room);

        // Charisma is client-side now: it starts at 0 on room open and lives in
        // seat state, so no initial fetch is shipped here.
        $collections = [
            'achievements'      => $this->achievementLevels((int) $owner_id),
            'boxes'             => app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->boxesPayload($room->id, Auth::id()),
            'open_boom'       => $openBoom ? new RoomBoomResource($openBoom) : null,
        ];
        return Common::apiResponse(true, 'successfully', $collections);
    }

    public function extraDataRoom(Request $request)
    {

        $roomId = $request->room_id;
        $room = $roomId
            ? Room::find($roomId)
            : Room::where('uid', $request->owner_id)->where('type', 'audio')->first();
        if (!$room) return Common::apiResponse(false, 'No Room Founded');
        $owner_id = $room->uid;

        $openBoom = $this->openBoomFor($room);

        // Charisma is client-side now: it starts at 0 on room open and lives in
        // seat state, so no initial fetch is shipped here.
        $collections = [
            'achievements'      => $this->achievementLevels((int) $owner_id),
            'boxes'             => app(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class)->boxesPayload($room->id, Auth::id()),
            'open_boom'       => $openBoom ? new RoomBoomResource($openBoom) : null,
        ];
        return Common::apiResponse(true, 'successfully', $collections);
    }
}
