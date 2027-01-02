<?php

namespace Modules\Family\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyReport;

class FamilyReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'family_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(FamilyReport::REASONS)],
            'details' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $user = $request->user();
        $family = Family::query()->find($data['family_id']);
        if ($family === null) {
            return Common::apiResponse(false, __('Family not found'), null, 404);
        }
        if ((int) $family->user_id === (int) $user->id || (int) $user->family_id === (int) $family->id) {
            return Common::apiResponse(false, __('You cannot report your own family'), null, 422);
        }

        FamilyReport::query()->updateOrCreate(
            ['reporter_id' => $user->id, 'family_id' => $family->id],
            ['reason' => $data['reason'], 'details' => $data['details'] ?? null],
        );

        return Common::apiResponse(true, __('report submitted'), null, 201);
    }
}
