<?php

namespace Modules\Banners\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Banners\Entities\Banner;
use Modules\Banners\Entities\UserBannerShow;
use Modules\Banners\Http\Resources\BannerResource;
use Modules\Banners\Services\BannerLinks;
use Illuminate\Support\Facades\Auth;

class BannerController extends Controller
{
    /** the opening banner: the next published one this user has not been shown (all seen: the list starts over, at a random one) */
    public function index2()
    {
        $user = Auth::user();

        $banner = $this->nextBannerFor($user->id, now());

        try {
            $this->recordShown($user->id, $banner);

            return Common::apiResponse(true, 'successful', $banner ? new BannerResource($banner) : null);
        } catch (\Exception $exception) {
            return Common::apiResponse(false, 'failed', null);
        }
    }

    private function published()
    {
        $now = now();

        return Banner::query()->where('is_active', true)->whereNotNull('publish_at')->where('publish_at', '<=', $now)
            ->where(fn ($shown) => $shown->whereNull('expire')->orWhere('expire', 0)->orWhereRaw('DATE_ADD(publish_at, INTERVAL expire DAY) > ?', [$now]))
            ->when(! BannerLinks::eventsAvailable(), fn ($q) => $q->where(fn ($e) => $e->whereNull('event_type')->orWhere('event_type', '')));
    }

    private function nextBannerFor(int $userId, $now): ?Banner
    {
        $seenIds = UserBannerShow::whereHas('banner', function ($q) use ($now) {
            $q->where('is_active', true)
                ->whereNotNull('publish_at')
                ->where(function ($subQuery) use ($now) {
                    $subQuery->whereRaw('DATE_ADD(publish_at, INTERVAL COALESCE(expire, 0) DAY) > ?', [$now])
                        ->orWhereNull('expire')
                        ->orWhere('expire', 0);
                });
        })
            ->where('user_id', $userId)
            ->pluck('banner_id');

        $banner = $this->published()->whereNotIn('id', $seenIds)->inRandomOrder()->first();

        if (! $banner) {
            UserBannerShow::where('user_id', $userId)->delete();

            return $this->published()->inRandomOrder()->first();
        }

        return $banner;
    }

    private function recordShown(int $userId, ?Banner $banner): void
    {
        if ($banner && ! UserBannerShow::where('user_id', $userId)->where('banner_id', $banner->id)->exists()) {
            UserBannerShow::create(['user_id' => $userId, 'banner_id' => $banner->id]);
        }
    }
}
