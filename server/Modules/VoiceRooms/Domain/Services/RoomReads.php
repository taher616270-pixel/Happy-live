<?php

namespace Modules\VoiceRooms\Domain\Services;

use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Traits\MultiQueryPagination;

/**
 * Reading rooms: the lists, one room by id or owner, its admins and its visitors.
 */
class RoomReads
{
    use MultiQueryPagination;

    public function __construct(
        private readonly RoomRepository $repository,
    ) {}

    public function getAllRooms($request, bool $shared = false)
    {
        return $this->repository->all($request, [], $shared);
    }

    public function getAllMine($request, $user_id)
    {
        return $this->repository->mine($request, $user_id);
    }

    public function getUserRooms($request, $user_id)
    {
        return $this->repository->getUserRooms($request, $user_id);
    }

    public function userRooms($userId)
    {
        return  $this->repository->roomUsers($userId);
    }

    public function findRoom($id)
    {
        return $room = $this->repository->findRoom($id);
    }

    public function findRoomForShow($id)
    {
        return $this->repository->findRoomForShow($id);
    }

    public function findRoomUser($userId)
    {
        return $this->repository->findRoomUser($userId);
    }

    public function findAudioRoomUser($userId)
    {
        return $this->repository->findAudioRoomUser($userId);
    }

    public function findRoomUserByType($userId, $type)
    {
        return $this->repository->findRoomUserByType($userId, $type);
    }

    /**
     * @throws \Exception
     */
    public function roomAdmins($id)
    {
        $room = $this->repository->findRoomId($id, true);
        if (!$room) throw new \Exception(__('room not found'));

        if (empty($room->room_admin)) return collect();

        $adminIds = explode(',', $room->room_admin);
        return \App\Models\User::query()->select(\App\Support\UserColumns::existing([
            'id',
            'name',
            \App\Support\Identity\UserNumber::selectColumn(),
            'dress_1',
            'sender_level',
            'received_level'
        ]))->with([
            'profile:id,user_id,avatar',
        ])->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'user_packs_slim', 'user_eligible_packs'))->whereIn('id', $adminIds)->get();
    }

    public function getFirstRoomOwner($ownerId)
    {
        return \Modules\VoiceRooms\Gifts\Services\RoomGiftLedger::topSenderOfOwner((int) $ownerId);
    }

    public function roomUsers($request,)
    {
        $room = $this->findRoomUser($request->owner_id);
        if (!$room) throw new \Exception('Room not found');
        $currentPage = $request->page ?? 1;
        $visitors = null;

        if ($request->has('users') && $currentPage == 1) {
            $room->enableSaving      = false;
            $visitors      = $request->users ?? '';
        }

        $roomAdmin   = $room->room_admin ?? '';

        // Use repository to get visitor IDs if not provided in request
        if (isset($visitors)) {
            $roomVisitor = explode(',', $visitors);
        } else {
            $visitorRepo = app(\Modules\VoiceRooms\Repositories\RoomVisitorRepository::class);
            $roomVisitor = $visitorRepo->getVisitorIds($room->id)->toArray();
        }

        $roomAdmin        = explode(',', $roomAdmin);
        $roomAdminActive  = array_intersect($roomVisitor, $roomAdmin);

        $roomVisitorArray = array_diff($roomVisitor, array_merge($roomAdminActive, [$room->uid . '']));
        $users = app(\Modules\VoiceRooms\Domain\Repositories\RoomUsersRepository::class)->usersRoom($roomAdminActive);

        $usersCount        = count($roomVisitor);
        $countPrimary      = $users->count(['users.id']);
        $perPage           = 10;
        //        $diffCountWithPage = $countPrimary - ($perPage * $currentPage);

        $users = $users->paginate($perPage);

        if ($currentPage == 1 && in_array($room->uid, $roomVisitor)) {
            $allData[] = $room->owner;
            $allData   = array_merge($allData, $users->items());
        } else {
            $allData = $users->items();
        }

        $allData = collect($allData);
        $diffCountWithPage = $this->getDiffCountWithPage($countPrimary, $perPage, $currentPage);

        if ($diffCountWithPage < 0) {
            [$limit, $offset] = $this->getNewLimitAndOffset($countPrimary, $perPage, $currentPage);

            $anotherData =  app(\Modules\VoiceRooms\Domain\Repositories\RoomUsersRepository::class)->anotherUserRoom($roomVisitorArray, $limit, $offset);

            $allData = $allData->merge($anotherData);
        }
        return [$allData, $roomAdminActive];
    }

    public function index2(bool $withRooms = false)
    {
        // Room country filter list: countries is the single source of truth
        // and a disabled country must not be offered as a filter — honor
        // `status` (the repo's countryGet() predates the status column).
        $countries = \Modules\Profile\PersonalData\Entities\Country::query()
            ->select('id', 'name', 'e_name', 'flag', 'iso')
            ->where('status', 1)
            // an excluded region (App\Support\Regions\ExcludedRegions) is never offered, whatever an old row still says
            ->where(fn ($q) => $q->whereNull('iso')->orWhereNotIn('iso', \App\Support\Regions\ExcludedRegions::isos()))
            ->where(fn ($q) => $q->whereNull('iso3')->orWhereNotIn('iso3', \App\Support\Regions\ExcludedRegions::iso3s()));

        if (! $withRooms) {
            return $countries->orderByDesc('id')->get();
        }

        // "Open room" is what the room list shows (RoomRepository::all): an audio room with room_status 1,
        // whose owner still exists and is not a hidden-room owner (VIP privilege 16). The owner's country decides the country.
        // One grouped statement, kept 30 seconds: the home sheet asks on every open.
        $counts = collect(\Illuminate\Support\Facades\Cache::remember('voice_rooms:room_countries_counts', 30, fn () => \Modules\VoiceRooms\Entities\Room::query()
            ->join('users', 'users.id', '=', 'rooms.uid')
            ->whereNull('users.deleted_at')
            ->where('rooms.room_status', 1)
            ->where('rooms.type', 'audio')
            ->whereNotIn('rooms.uid', \Modules\VoiceRooms\Support\VipRoomPrivileges::hiddenRoomOwnerIds())
            ->whereNotNull('users.country_id')
            ->groupBy('users.country_id')
            ->selectRaw('users.country_id as country_id, COUNT(*) as rooms_count')
            ->pluck('rooms_count', 'country_id')
            ->all()));

        return $countries->whereIn('id', $counts->keys())->get()
            ->each(fn ($c) => $c->rooms_count = (int) $counts[$c->id])
            ->sort(fn ($a, $b) => [$b->rooms_count, $a->id] <=> [$a->rooms_count, $b->id])
            ->values();
    }
}
