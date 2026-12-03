<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\Chat\Http\Requests\ReactStoreRequest;
use Modules\Chat\Http\Services\ReactService;

class ChatReactsController extends Controller
{

    public function __construct(public ReactService $reactService)
    {

    }
    public function store(ReactStoreRequest $request)
    {

        try {

            $user = $request->user();
            $response = $this->reactService->handleReact(
                $user,
                $request->message_id,
                $request->react
            );

            if ($response['status'] !== 200) {
                return response()->json(['status' => $response['status'], 'message' => $response['message']], (int) $response['status']);
            }

            return response()->json([
                'status' => $response['status'],
                'react' => $response['react'],
                'message' => $response['message'],
            ]);

        } catch (\Throwable $e) {
            \Log::error('ChatReactsController::store failed', [
                'error' => $e->getMessage(),
            ]);
            return response()->json(['status' => 500, 'error' => __('chat::api_responses.something_went_wrong')], 500);
        }
    }


}
