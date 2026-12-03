<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Support\LinkPreview\Clean;
use Modules\Chat\Support\LinkPreview\LinkPreviews;
use Modules\Chat\Support\LinkPreview\LinkPreviewSettings;

class LinkPreviewController extends Controller
{
    public function show(Request $request, LinkPreviews $previews): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2048']]);

        $url = Clean::url($data['url']);
        try {
            $card = $url !== null && LinkPreviewSettings::enabled() ? $previews->preview($url, (int) $request->user()->id, true) : null;
        } catch (\Throwable $e) {
            Log::warning('The link preview of the composer failed', ['error' => $e->getMessage()]);
            $card = null;
        }

        return response()->json(['preview' => LinkPreviews::payload($card)]);
    }
}
