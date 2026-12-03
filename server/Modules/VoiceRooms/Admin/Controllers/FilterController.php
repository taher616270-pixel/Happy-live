<?php

namespace Modules\VoiceRooms\Admin\Controllers;

use Modules\VoiceRooms\Entities\Room;

use Encore\Admin\Auth\Permission;
use Illuminate\Http\Request;

class FilterController
{
    public function rooms(Request $request)
    {
        Permission::check('browse-rooms');

        $q = $request->get('q');

        return Room::query()
            ->where(function ($query) use ($q) {
                $query
                    ->orWhere('room_name', 'like', "%{$q}%")
                    ->orWhere('id', $q)->orWhereHas('owner', function ($query) use ($q) {
                        $query->where('uid', $q);
                    });
            })
            ->paginate(null, ['id', 'room_name as text']);
    }
}
