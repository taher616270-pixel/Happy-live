<?php

namespace Modules\Vip\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use App\Support\FeatureCalls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Vip\Support\VipIconPictures;

/**
 * The VIP badge of many people in one read, for the identity row of a list (the comments under a post, a list of cards).
 * `GET vip/identity?user_ids[]=12&user_ids[]=15` (at most 50) answers `{"12": {vip_img, vip_anim, vip_anim_type, vip_aspect}, "15": {...}}`;
 * a person with no icon (or a server without the store) has empty values, so the app knows he was asked.
 */
class VipIdentityController extends Controller
{
    public const MAX_USERS = 50;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:' . self::MAX_USERS],
            'user_ids.*' => ['integer', 'min:1'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $data['user_ids'])));

        $found = (array) FeatureCalls::call('mall.vip_icons_media', [], $ids);

        $out = [];
        foreach ($ids as $id) {
            $out[(string) $id] = VipIconPictures::identityRow($found[$id] ?? null);
        }

        return Common::apiResponse(true, 'ok', $out);
    }
}
