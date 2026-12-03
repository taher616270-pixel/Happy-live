<?php

namespace Modules\Profile\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Profile\Entities\ProfileReport;

class ProfileReportController extends Controller
{
    /** POST api/profile/reports: a person reports another person from his profile (never himself, and the other must exist) */
    public function store(Request $request): JsonResponse
    {
        $me = $request->user();

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1', Rule::exists('users', 'id')->whereNull('deleted_at'), Rule::notIn([$me->id])],
            'type' => ['required', Rule::in(ProfileReport::TYPES)],
            'details' => ['required', 'string', 'min:' . ProfileReport::DETAILS_MIN, 'max:' . ProfileReport::DETAILS_MAX],
            'image' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ], [
            'user_id.not_in' => __('profile::feature.cannot_report_yourself'),
        ]);

        $image = $request->hasFile('image') ? Common::upload('profile_reports', $request->file('image')) : null;

        ProfileReport::create([
            'reporter_id' => $me->id,
            'reported_user_id' => (int) $data['user_id'],
            'type' => $data['type'],
            'details' => $data['details'],
            'image' => $image,
        ]);

        return Common::apiResponse(true, __('profile::feature.report_sent'), null, 201);
    }
}
