<?php

namespace Modules\VoiceRooms\Admin\Controllers\Concerns;

use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomCategory;
use App\Models\User;
use Encore\Admin\Layout\Content;
use Illuminate\Support\ViewErrorBag;

/**
 * The room profile page (admins, gifts, visitors, blacklist; a feature adds its own tabs through RoomProfileTabs): one copy for the
 * admin, region and country screens of /rooms and /live-rooms (#456 step 4). It was four, and
 * the portals' two had fallen behind the admin's: they read the microphone positions from the
 * legacy rooms.microphone CSV instead of room_microphones, and paged the visitors in PHP.
 *
 * The host supplies constrainRoomsToPortal() (its tenancy; the admin's is none).
 */
trait RoomProfileTrait
{
    /** The /rooms profile opens on its first tab; the live-rooms one has always opened as it is. */
    protected function roomProfileNeedsATab(): bool
    {
        return true;
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    protected function showRoomProfile($id, Content $content)
    {
        if ($this->roomProfileNeedsATab() && !request()->has('tab')) {
            return redirect(url()->current() . '?tab=admins');
        }

        // The screen's scope applies to the lookup itself: another tenancy's room is a 404.
        $room = $this->constrainRoomsToPortal(
            Room::with(['owner.profile', 'roomLevel', 'roomCategory', 'microphones.user.profile'])
        )->withCount('roomVisitors')->findOrFail($id);

        // 1. Admins
        $adminIds = collect(explode(',', $room->room_admin))->filter();
        $admins = User::whereIn('id', $adminIds)
            ->with('profile')
            ->get();

        // 2. Gifts
        $giftQuery = $room->gifts()
            ->with(['gift', 'sender.profile', 'receiver.profile']);

        if (request('sender_id')) {
            $giftQuery->where('sender_id', request('sender_id'));
        }
        if (request('receiver_id')) {
            $giftQuery->where('receiver_id', request('receiver_id'));
        }
        if (request('start_at')) {
            $giftQuery->whereDate('created_at', '>=', request('start_at'));
        }
        if (request('end_at')) {
            $giftQuery->whereDate('created_at', '<=', request('end_at'));
        }
        $gifts = $giftQuery->orderByDesc('created_at')->paginate(15);
        $totalDiamonds = $giftQuery->sum('giftPrice');

        // 3. Visitors, Microphone, Blacklist, Pagination
        // Mic positions
        $micPositions = [];
        $microphones = $room->microphones
            ->filter(fn($mic) => !is_null($mic->user_id) && $mic->user_id > 0)
            ->sortBy('position')
            ->values();
        foreach ($microphones as $mic) {
            $micPositions[$mic->user_id] = $mic->position + 1;
        }


        // Blacklist
        $blackList = [];
        if ($room->room_black) {
            $blackListItems = explode(',', $room->room_black);
            foreach ($blackListItems as $item) {
                $parts = explode('#', $item);
                if (count($parts) === 3) {
                    $userId   = $parts[0];
                    $kickTime = $parts[1];
                    $duration = $parts[2];
                    $endTime = $kickTime + $duration;
                    if (time() < $endTime) {
                        $blackList[$userId] = [
                            'kick_time' => $kickTime,
                            'duration'  => $duration / 60, // minutes
                            'remaining' => ceil(($endTime - time()) / 60) // min remaining
                        ];
                    }
                }
            }
        }

        // Main visitors collection: paginate at the DB level and order by mic
        // position (nulls last) via a correlated subquery so the full set is
        // never loaded into memory.
        $micPositionSub = \DB::table('room_microphones')
            ->select('position')
            ->whereColumn('room_microphones.user_id', 'room_visitors.user_id')
            ->where('room_microphones.room_id', $room->id)
            ->whereNotNull('room_microphones.user_id')
            ->where('room_microphones.user_id', '>', 0)
            ->limit(1);

        $visitors = $room->roomVisitors()
            ->with('user.profile')
            ->select('room_visitors.*')
            ->selectSub($micPositionSub, 'mic_sort_position')
            ->orderByRaw('mic_sort_position IS NULL ASC')
            ->orderBy('mic_sort_position')
            // visitors with no microphone tie on the keys above: without a last one, which
            // visitors fill page 1 and which page 2 changes from one request to the next
            ->orderBy('room_visitors.id')
            ->paginate(15);

        $visitors->getCollection()->transform(function ($visitor) use ($micPositions, $blackList) {
            $visitor->mic_position = $micPositions[$visitor->user_id] ?? null;
            $visitor->kick_info = $blackList[$visitor->user_id] ?? null;
            return $visitor;
        });

        $roomTypes = RoomCategory::where('enable', 1)->get();

        // panel_room_profile_tabs: tabs the features add; only the active one's body is rendered
        $featureTabs = \Modules\VoiceRooms\Admin\RoomProfileTabs::visibleTo(\Encore\Admin\Facades\Admin::user());
        $featureTabBody = \Modules\VoiceRooms\Admin\RoomProfileTabs::render((string) request('tab'), $room, request(), \Encore\Admin\Facades\Admin::user());

        return parent::show($id, $content
            ->title(__('Room Profile'))
            ->description(__('Room Details'))
            ->body(view('voice_rooms::room_profile', [
                'room'          => $room,
                'admins'        => $admins,
                'gifts'         => $gifts,
                'totalDiamonds' => $totalDiamonds,
                'visitors'      => $visitors,
                'roomTypes'     => $roomTypes,
                'featureTabs'   => $featureTabs,
                'featureTabBody' => $featureTabBody,
                'errors' => new ViewErrorBag(),
            ])));
    }
}
