<?php

namespace Modules\Gifts\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Gifts\Http\Resources\GiftResource;
use Modules\Gifts\Repositories\GiftRepository;

class GiftController extends Controller
{
    public function __construct(private GiftRepository $giftRepository) {}

    public function getByCategory(Request $request)
    {
        // NOTE: legacy clients send the category id in the `type` param, so the same
        // value is fed into both $categoryId and $type below. We intentionally keep
        // this behavior; invalidation no longer depends on the cache key shape since
        // the whole 'gifts' tag is flushed on any gift/category mutation.
        $categoryId = $request->input('type');
        $type       = $request->input('type');
        $gifts = $this->giftRepository->getByCategory($categoryId, $type);

        // the name in the language of the reader: the column holds the default language's text, the other languages come from the translation system
        // (one read for the whole list). The models are copied first: the list may come from a cache that hands out the same objects to everybody.
        $names = \App\Support\I18n\Translated::many($gifts, 'name');
        $gifts = $gifts->map(function ($gift) use ($names) {
            $name = $names[$gift->getKey()] ?? '';

            return $name === '' ? $gift : tap(clone $gift, fn ($copy) => $copy->setAttribute('name', $name));
        });

        // the badges features put on gifts: one question for the whole list
        $request->attributes->set('gift_badges', \Modules\Gifts\Support\Gifts\GiftBadges::forGifts($gifts->pluck('id')->all(), $request->user()?->id));

        return Common::apiResponse(true, '', GiftResource::collection($gifts), 200);
    }
}
