<?php

namespace Modules\Live\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Live\Models\LiveReport;

class LiveReportsController extends Controller
{
    /** POST api/live/reports: a person reports another person met inside a broadcast (never himself) */
    public function store(Request $request): JsonResponse
    {
        $me = $request->user();

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1', 'exists:users,id', Rule::notIn([$me->id])],
            'type' => ['required', Rule::in(LiveReport::TYPES)],
            'details' => ['required', 'string', 'min:' . LiveReport::DETAILS_MIN, 'max:' . LiveReport::DETAILS_MAX],
            'image' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ], [
            'user_id.not_in' => __('live::feature.cannot_report_yourself'),
        ]);

        $image = $request->hasFile('image') ? Common::upload('live_reports', $request->file('image')) : null;

        LiveReport::create([
            'reporter_id' => $me->id,
            'reported_user_id' => (int) $data['user_id'],
            'type' => $data['type'],
            'details' => $data['details'],
            'image' => $image,
        ]);

        return Common::apiResponse(true, __('live::feature.report_sent'), null, 201);
    }
}
