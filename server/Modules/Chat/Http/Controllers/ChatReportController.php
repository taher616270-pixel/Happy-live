<?php

namespace Modules\Chat\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Chat\Entities\ChatReport;
use Modules\Chat\Exceptions\GroupException;
use Modules\Chat\Http\Services\ChatReportService;

class ChatReportController extends Controller
{
    public function __construct(private ChatReportService $reports)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_type' => ['required', Rule::in(ChatReport::targetTypes())],
            'target_id' => ['required', 'integer', 'min:1'],
            'chat_room_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'required_without:chat_room_id', Rule::in(ChatReport::REASONS)],
            'details' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->reports->report(
                $request->user(),
                $data['target_type'],
                (int) $data['target_id'],
                $data['reason'] ?? null,
                $data['details'] ?? null,
                isset($data['chat_room_id']) ? (int) $data['chat_room_id'] : null
            );
        } catch (GroupException $e) {
            return Common::apiResponse(false, $e->getMessage(), null, $e->getStatus());
        }

        return Common::apiResponse(true, __('report submitted'), null, 201);
    }
}
