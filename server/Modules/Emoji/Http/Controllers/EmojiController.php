<?php

namespace Modules\Emoji\Http\Controllers;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Modules\Emoji\Services\EmojiService;
use App\Http\Controllers\Controller;
use Modules\Emoji\Http\Resources\EmojiResource;
use Modules\Emoji\Http\Resources\EmojiCategoryResource;
use Modules\Emoji\Entities\EmojiCategory;

class EmojiController extends Controller
{
    public function __construct(private EmojiService $emojiService) {}
    public function all(Request $request)
    {
        $data = $this->emojiService->all($request);

        return Common::apiResponse(1, '', EmojiResource::collection($data), 200);
    }

    public function categories(Request $request)
    {
        $categories = \Illuminate\Support\Facades\Cache::remember('emoji_categories', 300, function () {
            return EmojiCategory::orderBy('sort', 'asc')->get();
        });
        return Common::apiResponse(1, '', EmojiCategoryResource::collection($categories));
    }
}
