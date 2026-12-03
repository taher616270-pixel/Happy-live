<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\LuckyBox\Entities\BoxUse;

/**
 * The "Boxes" tab of the panel's room profile (admin/rooms/{id}?tab=boxes): the boxes thrown into this room, filtered by type and
 * status. Registered through RoomProfileTabs by the rooms' provider only while the lucky box is installed.
 */
final class RoomBoxesTab
{
    public function render(Model $room, Request $request): View
    {
        $query = BoxUse::where('venue_id', $room->id)->with(['user.profile', 'picks', 'box']);

        if ($request->query('type') !== null && $request->query('type') !== '') {
            $query->where('type', $request->query('type'));
        }

        switch ($request->query('status')) {
            case 'active':
                $query->where('is_closed', false)->where('end_at', '>', now()->timestamp);
                break;
            case 'closed':
                $query->where('is_closed', true);
                break;
            case 'expired':
                $query->where('end_at', '<=', now()->timestamp);
                break;
        }

        return view('voice_rooms::admin.room_boxes', [
            'boxes' => $query->orderByDesc('created_at')->paginate(15),
        ]);
    }
}
