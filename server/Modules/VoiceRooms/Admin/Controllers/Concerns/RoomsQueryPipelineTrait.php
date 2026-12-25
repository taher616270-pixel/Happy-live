<?php

namespace Modules\VoiceRooms\Admin\Controllers\Concerns;

use App\Helpers\Common;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Encore\Admin\Grid;
use Illuminate\Support\Facades\Cache;

/**
 * The query behind the /rooms and /live-rooms grids - tabs, base query and its order, one query
 * per filter tab, the filter form - one copy for the admin, region and country screens.
 * Four copies had drifted: the admin's were newer (the order matches the API's
 * RoomRepository::all, a Countries tab and filter, qualified columns so joins work), the portals'
 * the older ones.
 *
 * The host supplies scopeRoomsGrid() (which rooms the screen lists: audio rooms, or live ones that
 * are live now) and constrainGridToPortalCountries() (its tenancy).
 */
trait RoomsQueryPipelineTrait
{
    /** Which rooms this screen lists, applied to the grid's model before anything else. */
    abstract protected function scopeRoomsGrid($query): void;

    protected function buildTabsHeader(string $filterType): string
    {
        // Not cached: the links carry this request's own URL (portal prefix and query string), and a
        // cache keyed by the filter alone served whichever panel asked first to all of them.
        return (function () use ($filterType) {
            $tabs = [

                'all'         => __('voicerooms::dashboard.all'),
                'popular'     => __('voicerooms::dashboard.popular'),
                'last_create' => __('voicerooms::dashboard.new'),
                'pk'          => __('voicerooms::dashboard.pk'),
                'close_room'  => __('voicerooms::dashboard.close_room'),
                'hide_room'   => __('rooms.hidden_rooms'),
                'country'     => __('voicerooms::dashboard.country'),
            ];

            $html = '<div class="nav-tabs-custom"><ul class="nav nav-tabs">';
            foreach ($tabs as $key => $label) {
                $active = $filterType === $key ? 'active' : '';
                $url = request()->fullUrlWithQuery(['filter' => $key]);
                $html .= "<li class='{$active}'><a href='{$url}' class='tab-link'>{$label}</a></li>";
            }
            $html .= '</ul></div>';

            $html .= <<<HTML
                <script>
                    panelReady(function () {
                        const tabLinks = document.querySelectorAll('.tab-link');
                        const loader = document.getElementById('tab-loading');
                        tabLinks.forEach(function (tab) {
                            tab.addEventListener('click', function (e) {
                                e.preventDefault();
                                loader.style.display = 'block';
                                tabLinks.forEach(t => t.style.pointerEvents = 'none');
                                setTimeout(() => {
                                    window.location.href = tab.getAttribute('href');
                                }, 300);
                            });
                        });
                    });
                </script>
            HTML;

            return $html;
        })();
    }

    protected function setupBaseModel(Grid $grid, $user): void
    {
        $this->scopeRoomsGrid($grid->model());

        $grid->model()
            ->select(
                'rooms.id',
                'rooms.uid',
                'rooms.microphone',
                'rooms.pin',
                'rooms.max_admin',
                'rooms.is_top',
                'rooms.top_room',
                'rooms.room_name',
                'rooms.room_cover',
                'rooms.room_admin',
                'rooms.session',
                'rooms.level',
                'rooms.level_id',
                \DB::raw("
        CASE rooms.room_status
            WHEN 1 THEN 100
            WHEN 2 THEN 10
            ELSE 80
        END AS status_priority,
        (SELECT GROUP_CONCAT(user_id)
         FROM room_visitors
         WHERE room_visitors.room_id = rooms.id) AS visitor_ids
     ")
            )

            ->with([
                'roomLevel',
                // sender_level / received_level and the senderLevel / receiverLevel relations are the levels feature's: a server without it has neither
                'owner' => fn($q)  => $q->with(array_merge([
                    'profile:id,user_id,avatar',
                    'country:id,flag,name,e_name',
                ], \App\Support\KnownRelations::of(\App\Models\User::class, ['senderLevel', 'receiverLevel'])))->select(\App\Support\UserColumns::existing(['id', 'uid', 'name', 'country_id', 'sender_level', 'received_level'])),
                'microphones' => function ($q) {
                    $q->orderBy('position');
                },
                'microphones.user:id,name',
                'microphones.user.profile:id,user_id,avatar',

            ])
            ->withCount('roomVisitors');

        $this->constrainGridToPortalCountries($grid->model());

        // ✅ ترتيب الغرف (same as API endpoint RoomRepository::all)
        // rooms with room_status = 0 always at end
        $orderSql = [];
        $orderSql[] = 'CASE WHEN rooms.room_status = 0 THEN 1 ELSE 0 END ASC';
        $orderSql[] = 'pin DESC';
        $orderSql[] = 'is_top = 1 DESC';
        $orderSql[] = 'room_visitors_count DESC';
        $orderSql[] = 'hour_hot DESC';

        if (request()->online == 1) {
            $grid->model()->whereHas('roomVisitors');
        }

        $grid->model()->orderByRaw(implode(', ', $orderSql));
    }

    protected function applyFilterType(Grid $grid, string $filterType, $user): void
    {
        // ✅ Same filter ordering as API RoomRepository::all()
        // Base ordering (pin, is_top, room_visitors_count, hour_hot) is already set in setupBaseModel
        switch ($filterType) {
            case 'boss':
                $cacheKey = "user:{$user->id}:rooms:boss";
                $roomIds = Cache::remember($cacheKey, 60, function () use ($user) {
                    return EnteredRoom::query()
                        ->where('uid', $user->id)
                        ->orderByDesc('entered_at')
                        ->pluck('rid')
                        ->toArray();
                });
                $grid->model()->whereIn('id', $roomIds);
                break;

            case 'trend':
                $grid->model()
                    ->orderByDesc('top_room')
                    ->orderByDesc('session');
                break;

            case 'popular':
                $grid->model()
                    ->orderByDesc('top_room');
                break;

            case 'last_create':
                $grid->model()
                    ->where('created_at', '>=', \Modules\VoiceRooms\Support\NewRooms::since())
                    ->orderByDesc('id');
                break;

            case 'pk':
                $grid->model()
                    ->has('lastPk');
                break;

            case 'party':
                $grid->model()
                    ->whereHas('roomCategory', fn($q) => $q->where('type', 'party'));
                break;

            case 'recently':
            case 'festival':
                $grid->model()
                    ->orderByDesc('top_room')
                    ->orderByDesc('session');
                break;

            case 'interested':
                $cacheKey = "user:{$user->id}:rooms:interested";
                $roomTypes = Cache::remember($cacheKey, 60, function () use ($user) {
                    return EnteredRoom::query()
                        ->where('uid', $user->id)
                        ->where('entered_at', '>=', now()->subDay())
                        ->with('room:id,room_type')
                        ->get()
                        ->pluck('room.room_type')
                        ->unique()
                        ->toArray();
                });

                if (!empty($roomTypes)) {
                    $grid->model()
                        ->whereIn('room_type', $roomTypes)
                        ->orderByDesc('top_room')
                        ->orderByDesc('session');
                }
                break;

            case 'nearby':
                $coords = [$user->lat, $user->long, $user->lat];
                $grid->model()
                    ->selectRaw(
                        'rooms.*, (6371 * acos(cos(radians(?)) * cos(radians(owner.lat)) * cos(radians(owner.long) - radians(?)) + sin(radians(?)) * sin(radians(owner.lat)))) AS distance',
                        $coords
                    )
                    ->join('users as owner', 'rooms.uid', '=', 'owner.id')
                    ->orderBy('distance');
                break;

            case 'top_gift':
                $grid->model()
                    ->withSum('gifts as total_gift_exp', 'giftPrice')
                    ->orderByDesc('total_gift_exp');
                break;

            case 'close_room':
                $grid->model()->whereHas('bans');
                break;

            case 'hide_room':
                $grid->model()->whereHas('owner')
                    ->whereIn('rooms.uid', \Modules\VoiceRooms\Support\VipRoomPrivileges::hiddenRoomOwnerIds());
                break;

            case 'country':
                $grid->model()
                    ->join('users', 'rooms.uid', '=', 'users.id')
                    ->join('countries', 'users.country_id', '=', 'countries.id')
                    ->orderBy('countries.id');
                break;

            default:
                // No extra ordering - base ordering handles it
                break;
        }
    }

    /**
     * Rooms that tie on every key above - the base order and the tab's own - come newest first. Without a
     * last key the engine returns ties in whatever order its plan finds them, so which rooms fill page 1
     * changed from one request to the next. After the tab's order, not inside the base one: the tabs'
     * keys (top_room, session ...) only ever broke ties, and must still do so.
     */
    protected function breakRoomOrderTies(Grid $grid): void
    {
        $grid->model()->orderBy('rooms.id', 'desc');
    }

    protected function setupFilters(Grid $grid): void
    {
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $input = $this->input;
                    $query->whereHas('owner', fn($q) => $q->where('name', 'like', "%$input%")
                        ->orWhereIn('users.id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $input))
                        ->orWhere('uid', 'like', "%$input%"));
                }, __('User'))->placeholder(__('Search by name or numId'));

                // $countries = Cache::rememberForever('filter_countries_list', function () {
                //     return \Modules\Profile\PersonalData\Entities\Country::query()->pluck('name', 'id');
                // });

                $locale = app()->getLocale(); // 'ar', 'en', etc.
                $column = $locale === 'ar' ? 'name' : 'e_name';

                $countries = \Modules\Profile\PersonalData\Entities\Country::query()->pluck($column, 'id');

                $filter->where(function ($query) {
                    if ($this->input) {
                        $query->whereHas('owner', fn($q) => $q->where('country_id', $this->input));
                    }
                }, __('Country'))->select($countries);
            });
        });
    }
}
