<?php

namespace Modules\Banners\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Banners\Http\Resources\HomeCarouselResource;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Services\BannerLinks;
use Modules\Banners\Support\Placements;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class HomeCarouselController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $displayType = $request->get('display_at');
        // the value is the caller's ("0" is no place, as the query below reads it): it reaches the cache key only as a place this feature offers, any other one is one fixed key
        $cachePlace = is_string($displayType) && in_array($displayType, Placements::ids(), true) ? $displayType : (in_array($displayType, [null, '', '0'], true) ? null : '_unknown');
        $now = Carbon::now();
        $offset = $now->format('P');
        // the country of the account itself: the app's country_id only says that the country carousel is wanted, never whose it is
        $userCountry = (int) $user->country_id > 0 ? (int) $user->country_id : null;

        if ($request->hasHeader('x-notification-id') && $user->notification_id !== $request->header('x-notification-id')) {
            $user->update(['notification_id' => $request->header('x-notification-id')]);
        }

        // Cache for 2 minutes (120 seconds). The version stamp is bumped by the
        // admin panel on every banner save/toggle, so a panel change invalidates
        // EVERY placement/country variant instantly — banners must appear in the
        // app the moment the admin saves, not up to 2 minutes later.
        $cacheKey = 'home_carousels_' . md5(json_encode([
            'ver' => Cache::get('home_carousels_ver', '0'),
            'events' => BannerLinks::eventsAvailable(),
            'display_type' => $cachePlace,
            'user_country' => $userCountry,
            'places' => Placements::ids(),
        ]));

        $items = Cache::remember($cacheKey, 120, function () use ($displayType, $now, $offset, $userCountry) {
            return HomeCarousel::query()
                ->with(['countryRows', 'displays'])
                ->where('enable', 1)
                // only the types this feature knows are served; an event banner only where the events feature is installed
                ->where(fn ($t) => $t->whereNull('type')->orWhereIn('type', ['normal', 'link', 'event']))
                ->when(! BannerLinks::eventsAvailable(), fn ($q) => $q->where(fn ($t) => $t->whereNull('type')->orWhere('type', '!=', 'event')))

                // a banner kept for some countries is served to the users of those countries only, in every place it shows
                ->where(fn ($q) => $q->whereDoesntHave('countryRows')
                    ->when($userCountry !== null, fn ($own) => $own->orWhereHas('countryRows', fn ($rows) => $rows->where('country_id', $userCountry))))
                // a place nobody offers (one an old server still holds rows for) serves nothing
                ->when($displayType && ! in_array($displayType, Placements::ids(), true), fn ($q) => $q->whereRaw('1 = 0'))
                // asked for no place: the banners that show in at least one place this feature offers
                ->when(! $displayType, fn ($q) => $q->whereHas('displays', fn ($sub) => $sub->whereIn('display_type', Placements::ids())))
                ->when($displayType, function ($q) use ($displayType, $now, $offset) {
                    $q->whereHas('displays', function ($sub) use ($displayType, $now, $offset) {
                        $sub->where('display_type', $displayType)->where('status', 1)
                            ->where(function ($inner) use ($now, $offset) {
                                $inner->whereRaw("
                                    CONVERT_TZ(end_at, '+00:00', ?) > ?
                                    ", [$offset, $now])
                                    ->orWhere('duration', 0)
                                    ->orWhereNull('end_at');
                            });
                    });
                })
                ->orderBy('sort')
                ->get();
        });

        // the countries of the banners shown per country: the profile feature names them (one question for the page)
        $countryIds = $items->flatMap->country_ids->unique()->values()->all();
        $countryCards = BannerLinks::countryCards($countryIds);
        foreach ($items as $item) {
            $item->setAttribute('country_list', collect($item->country_ids)->filter(fn ($id) => isset($countryCards[$id]))
                ->map(fn ($id) => ['id' => $id] + $countryCards[$id])->values()->all());
        }

        return Common::apiResponse(1, '', HomeCarouselResource::collection($items));
    }
}
