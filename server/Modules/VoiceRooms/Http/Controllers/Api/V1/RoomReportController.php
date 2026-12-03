<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\VoiceRooms\Entities\RoomReport;

class RoomReportController extends Controller
{
    /** A person reports another person from inside a room: the kind, the words, a picture if wanted. Never about oneself. */
    public function store(Request $request)
    {
        $reporterId = (int) $request->user()->id;

        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:users,id', Rule::notIn([$reporterId])],
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'type_report' => ['required', 'string', Rule::in(RoomReport::TYPES)],
            'report_content' => ['required', 'string', 'min:10', 'max:1000'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'id.not_in' => __('You cannot report yourself'),
        ]);

        $image = $request->hasFile('image')
            ? Common::upload('reports', $request->file('image'), null, ['image/jpeg', 'image/png', 'image/webp'], 2)
            : null;

        RoomReport::create([
            'reporter_id' => $reporterId,
            'reported_user_id' => (int) $data['id'],
            'room_id' => (int) $data['room_id'],
            'type' => $data['type_report'],
            'details' => $data['report_content'],
            'image' => $image,
        ]);

        return Common::apiResponse(true, __('has been sent'), null, 200);
    }
}
