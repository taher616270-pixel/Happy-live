<?php

namespace Modules\VoiceRooms\Admin\Controllers;

use App\Admin\Presenters\UserPresenter;
use Modules\VoiceRooms\Entities\KickRecord;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Modules\VoiceRooms\Entities\RoomCategory;
use Encore\Admin\Layout\Row;
use Encore\Admin\Widgets\Box;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Encore\Admin\Facades\Admin;
use App\Models\Admin as AdminModel;
use Encore\Admin\Layout\Content;
use Modules\VoiceRooms\Admin\Controllers\Concerns\RoomsPortalTrait;
use Illuminate\Support\Facades\Cache;
use App\Admin\Controllers\MainController;

class RoomController extends MainController
{
    use RoomsPortalTrait;
    use \Modules\VoiceRooms\Admin\Controllers\Concerns\PinRoomModalScript;

    public $permission_name = 'rooms';

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */

    protected function decorateRoomsGrid(Grid $grid): void
    {
        $this->setupPinModalScript();
    }

    protected function roomsScreenIsAdmin(): bool
    {
        return true;
    }

    /** The platform admin sees every room (narrowed only by the country picked in the panel's filter). */
    protected function constrainRoomsToPortal($query)
    {
        return $query;
    }

    protected function constrainGridToPortalCountries($query): void
    {
        $countryIds = Common::filteredAreaIds();

        if ($countryIds) {
            $query->whereHas('owner.country', function ($q) use ($countryIds) {
                $q->whereIn('id', $countryIds);
            });
        }
    }

    /** No tenancy to check: a batch delete such as 3,4,5 goes straight to the form. */
    protected function authorizeRoomForPortal($id): void
    {
    }

    protected function portalRoomShowUrl($id): string
    {
        return url("admin/rooms/{$id}");
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */

    protected function defineGridColumns($grid)
    {
        $maxRoomAdmin = Common::getConfig('max_room_admin') ?? 4;

        // Preload users for this page only
        $grid->model()->with('microphones')->collection(function ($collection) {
            // collect all microphone user IDs from the current page rows
            $allIds = $collection->flatMap(function ($row) {
                return array_filter(explode(',', (string) $row->microphone));
            })->unique()->values()->all();

            // fetch all needed users once
            $users = collect();
            if (!empty($allIds)) {
                $users = User::select(['id', 'name'])
                    //->with('profile:id,user_id,avatar')
                    ->whereIn('id', $allIds)
                    ->get()
                    ->keyBy('id');
            }

            // attach a ready-to-use collection on each row
            $collection->each(function ($row) use ($users) {
                $ids = array_filter(explode(',', (string) $row->microphone));
                $row->microphone_users = collect($ids)
                    ->map(fn($id) => $users->get($id))
                    ->filter()
                    ->values();
            });

            return $collection; // IMPORTANT: return the collection
        });

        $grid->column('pin', __('Pin Status'))->display(function ($pin) {
            return $pin == 1
                ? '<span class="text-success"> <i class="fa fa-thumb-tack"></i></span>'
                : '<span class="text-muted"> </span>';
        });

        $grid->id(__('ID'));

        $grid->column('room_name', __('room'))->display(function ($name) {

            // rooms.room_name is set by the room owner from inside the app, and it is
            // interpolated into the raw HTML string returned below. The order is the
            // whole point:
            //   1. drop invalid UTF-8 - preg_replace with /u returns NULL on a bad
            //      sequence, which would blank the column instead of escaping it;
            //   2. strip control characters;
            //   3. truncate while the value is still RAW, so a cut can never land
            //      inside an entity and split it into live markup;
            //   4. escape exactly once, last.
            // Escaping before truncating, or escaping twice, is how a room called
            // "A & B" reaches the page as "A &amp;amp; B".
            $name = mb_convert_encoding((string) $name, 'UTF-8', 'UTF-8');
            $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);

            if (mb_strlen($name) > 50) {
                $name = mb_substr($name, 0, 50) . ' ...';
            }

            $name = e($name);

            $path = $this->room_cover;
            $id = $this->id;

            $defaultImage = asset("images/room.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            // getImagePath() returns a raw, unescaped URL - it also feeds JSON API
            // responses and Blade {{ }} contexts, so it must not escape itself.
            // This closure interpolates it into a hand-built HTML string, so the
            // escaping belongs here, at the point of interpolation (same rule
            // already applied to $name below).
            $url = e($url);

            $levelimage = @$this->roomLevel?->img ? e(getImagePath(@$this->roomLevel->img ?? '')) : null;
            $levelImageHtml = '';

            if ($levelimage) {
                $levelImageHtml = "
                    <div class='pnl-mt-xs'>
                        <img src='{$levelimage}' class='pnl-img pnl-img--level' alt=''>
                    </div>
                ";
            }

            $roomUrl = url("admin/rooms/{$id}");
            return "
                <a href='$roomUrl' class='pnl-plain-link'>
                    <div class='pnl-row-c'>
                        <img src='$url' alt='Room Image' class='pnl-img pnl-img--room'>
                        <div>
                            <span class='pnl-pointer'>$name</span><br>
                            <span class='pnl-pointer'>ID: $id</span>
                             {$levelImageHtml}
                        </div>
                    </div>
               ";
        });

        $grid->column('owner_id', __('room owner'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->owner);
        });

        $grid->column('max_admin', __('Max Admin'))->display(function ($maxAdmin) use ($maxRoomAdmin) {
            $adminsCount = is_array($this->admins) ? count($this->admins) : 0;
            return $adminsCount . '/' . ($maxAdmin ?? $maxRoomAdmin);
        });

        $grid->column('id', __('Number of users'))->display(fn() => $this->room_visitors_count ?? 0);

        $grid->column(__('microphone'))->display(function () {

            $microphones = $this->microphones->sortBy('position');

            if ($microphones->isEmpty()) {
                return '';
            }

            $html = '<div class="pnl-mics">';

            foreach ($microphones as $mic) {
                $user = $mic->user;

                if (!$user) continue;

                $url = \App\Support\Avatar::of($user)
                    ? e(getImagePath(\App\Support\Avatar::of($user)))
                    : asset("images/businessman-icon.jpg");

                $name = e($user->name);
                $id   = e($user->id);
                $userUrl = admin_url('users/' . $user->id);
                $html .= <<<HTML
                <div class="pnl-mics__item" onclick="window.location.href='{$userUrl}'">
                    <img src="{$url}" title="{$name}" alt=""/>
                </div>
             HTML;
            }

            $html .= '</div>';

            return $html;
        });
    }

    public function getRoomMicrophones($roomId)
    {
        $room = Room::find($roomId);
        if (!$room) return response()->json([]);

        $users = collect(explode(',', $room->microphone))
            ->filter()
            ->map(function ($id) {
                return (int) $id;
            })
            ->filter()
            ->values()
            ->all();

        if (empty($users)) return response()->json([]);

        $profiles = User::with('profile:id,user_id,avatar')
            ->whereIn('id', $users)
            ->get()
            ->map(function ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar' => \App\Support\Avatar::of($user) ? getImagePath(\App\Support\Avatar::of($user)) : null,
                ];
            })
            ->values();

        return response()->json($profiles);
    }

    // New batched endpoint to fetch microphones for multiple rooms at once
    public function getRoomsMicrophones(Request $request)
    {
        $roomsParam = $request->get('rooms');
        if (!$roomsParam) return response()->json([]);

        $roomIds = is_array($roomsParam) ? $roomsParam : explode(',', $roomsParam);
        $roomIds = array_filter(array_map('intval', $roomIds));
        if (empty($roomIds)) return response()->json([]);

        // fetch microphone rows for all requested rooms in one query
        $micRows = \DB::table('room_microphones')
            ->whereIn('room_id', $roomIds)
            ->orderBy('position')
            ->get(['room_id', 'user_id', 'position']);

        $userIds = collect($micRows)->pluck('user_id')->filter()->unique()->values()->all();

        $users = [];
        if (!empty($userIds)) {
            $users = User::with('profile:id,user_id,avatar')
                ->whereIn('id', $userIds)
                ->get()
                ->keyBy('id');
        }

        $result = [];
        foreach ($micRows as $row) {
            if (!$row->user_id) continue;
            $u = $users->get($row->user_id);
            if (!$u) continue;
            $result[$row->room_id][] = [
                'id' => $u->id,
                'name' => $u->name,
                'avatar' => \App\Support\Avatar::of($u) ? getImagePath(\App\Support\Avatar::of($u)) : null,
                'position' => $row->position,
            ];
        }

        return response()->json($result);
    }

    /**
     * Flips a room's pin. Needs the pin-switch permission on rooms: the browse and
     * actions-switch permissions do not cover it.
     */
    public function togglePin(Room $room): JsonResponse
    {
        if (!Admin::user()->can('pin-switch-' . $this->permission_name) && !Admin::user()->can('*')) {
            abort(403);
        }

        $room->update(['pin' => !$room->pin]);

        return response()->json(['success' => true, 'message' => 'Pin updated successfully']);
    }

    public function updatePinStatus($id, Request $request)
    {
        if (!Admin::user()->can('actions-switch' . $this->permission_name) && !Admin::user()->can('*')) abort(403);
        try {
            $room = Room::findOrFail($id);
            $room->pin = request('pin');
            $room->save();

            return response()->json([
                'success' => true,
                'message' => request('pin')
                    ? 'Room pinned successfully'
                    : 'Room unpinned successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating pin status: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new Room);
        $this->disableFormTools($form);
        if (!$form->isEditing()) {
            $form->hidden('numid', __('numid'))->default(\Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid());
        } else {
            $form->text('numid', __('numid'));
        }
        $form->hidden('type', __('type'))->default('audio');
        $form->select('uid', __('owner room'))->options($this->ownerOptions())->ajax('/api/search/users7', 'id', 'name')->rules('required');
        $form->switch('room_status', __('room status'))->options(Common::getSwitchStates());
        $form->switch('top_room', __('top room'))->options(Common::getSwitchStates());
        $form->switch('pin', __('pin'))->options(Common::getSwitchStates());
        $form->text('room_name', __('room name'))->rules('required');
        $form->image('room_cover', __('room cover'));
        $form->text('room_description', __('room description'));
        $form->text('room_pass', __('room pass'))->rules('nullable|integer|digits:6');
        $form->hidden('is_afk', __('owner in'));
        $form->select('room_class')->options(function () {
            $options = [];
            $cats = RoomCategory::query()->where('enable', 1)->where('parent_id', 0)->get();
            foreach ($cats as $cat) {
                $options[$cat->id] = $cat->name;
            }
            return $options;
        })->load('room_type', '/admin/api/room-subcategories');
        $form->select('room_type', __('room type'))->options(function () {
            $options = [];
            $parentId = $this->room_class ?? 0;
            if ($parentId) {
                $cats = RoomCategory::query()->where('enable', 1)->where('parent_id', $parentId)->get();
                foreach ($cats as $cat) {
                    $options[$cat->id] = $cat->name;
                }
            }
            return $options;
        });
        $form->text('room_welcome', __('room welcome'));
        $form->number('sort_num', __('Sort Num'))->default(0);

        // Greys the sub-category select while it reloads after the class changes
        Admin::html(view('voice_rooms::admin.room_type_loading')->render());

        return $form;
    }

    protected function ownerOptions($editing = false)
    {
        return function ($value) use ($editing) {
            $ops = [];
            foreach (User::where('id', $value)->get() as $user) {
                $ops[$user->id] = $user->uid ?? $user->id . '_' . $user->name;
            }
            return $ops;
        };
    }

    public function removeAdmin(Request $request, $roomId)
    {
        if (!Admin::user()->can('actions-switch' . $this->permission_name) && !Admin::user()->can('*')) abort(403);
        $room = Room::findOrFail($roomId);
        $adminId = $request->admin_id;

        $admin = AdminModel::find($adminId);

        // Dual-delete through the repository: removes the room_administrators
        // row AND re-syncs the legacy rooms.room_admin string. Editing the
        // string alone left a stale table row, so the app's add_admin_to_room
        // kept answering 444 "already an administrator" for re-adds.
        app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)
            ->removeAdmin($room->id, (int) $adminId);
        $room->refresh();

        $adminName = $admin?->name ?? __('Unknown');
        $comment = __(':name has been removed from administrators.', ['name' => $adminName]);

        $d = [
            "messageContent" => [
                "message" => "banAdmin",
                "roomId" => $room->id,
                "adminId" => $adminId,
                "comment" => $comment
            ]
        ];
        $json = json_encode($d);

        RoomData::sendToStream('SendCustomCommand', $room->id, $room->uid, $json);

        return response()->json([
            'success' => true,
            'message' => __('Administrator removed successfully')
        ]);
    }

    public function addVisitor(Request $request, $roomId)
    {
        if (!Admin::user()->can('actions-switch' . $this->permission_name) && !Admin::user()->can('*')) abort(403);
        $room = Room::findOrFail($roomId);

        if ($room->roomVisitors()->where('user_id', $request->user_id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => __('User is already a visitor in this room')
            ]);
        }

        $room->roomVisitors()->create([
            'user_id' => $request->user_id,
            'created_at' => now()
        ]);

        return response()->json([
            'success' => true,
            'message' => __('Visitor added successfully')
        ]);
    }

    public function kickVisitor(Request $request, $roomId): JsonResponse
    {
        if (!Admin::user()->can('actions-switch' . $this->permission_name) && !Admin::user()->can('*')) abort(403);
        $room = Room::findOrFail($roomId);
        $visitorId = $request->user_id;
        $duration = $request->minutes ?? 5;

        if ($visitorId == $room->uid) {
            return response()->json([
                'success' => false,
                'message' => __('Cannot kick the room owner')
            ]);
        }

        // the panel is moderation: an administrator can remove a holder of kick protection (the app's owners and admins cannot)
        $blackList = $room->room_black;

        if (empty($blackList)) {
            $blackList = $visitorId . '#' . time() . '#' . ($duration * 60);
        } else {
            $list = explode(',', $blackList);
            $newList = [];

            foreach ($list as &$item) {
                $black = explode('#', $item);
                if (isset($black[0]) && $black[0] != $visitorId && $item !== "") {
                    $newList[] = $item;
                }
            }

            $newList = array_filter($newList);

            $blackList = implode(',', $newList) ?: null;
        }

        $room->room_black = $blackList;
        $room->save();

        \Modules\VoiceRooms\Services\RoomHands::quitHand($room->uid, $visitorId);

        $user = User::find($visitorId);
        if ($user) {
            $user->now_room_uid = 0;
            $user->save();
        }

        KickRecord::create([
            "kicked_user_id" => auth()->id(),
            "user_id" => $visitorId,
            "room_id" => $room->id,
            "type" => 'admin'
        ]);

        $message = __('voicerooms::api.blockRoom', [
            'name' => $user->name ?? 'Unknown',
            'actionName' => auth()->user()->name,
            'duration' => $duration
        ], 'ar');

        $d = [
            "messageContent" => [
                "message" => "kickVisitorOut",
                'duration' => $duration,
                "visitorId" => $visitorId,
                "comment" => $message
            ]
        ];
        $json = json_encode($d);

        RoomData::sendToStream('SendCustomCommand', $room->id, $room->uid, $json);

        \Modules\VoiceRooms\Services\RoomHands::calcTime($visitorId);

        return response()->json([
            'success' => true,
            'message' => __('Visitor kicked successfully')
        ]);
    }

    public function unbanVisitor(Request $request, $roomId): JsonResponse
    {
        if (!Admin::user()->can('actions-switch' . $this->permission_name) && !Admin::user()->can('*')) abort(403);
        $room = Room::findOrFail($roomId);
        $visitorId = $request->user_id;

        if (!$room->room_black) {
            return response()->json(['success' => false, 'message' => __('User is not banned')]);
        }

        $list = explode(',', $room->room_black);
        $newList = [];

        foreach ($list as $item) {
            $black = explode('#', $item);
            if ($black[0] != $visitorId) {
                $newList[] = $item;
            }
        }

        $room->room_black = implode(',', $newList);
        $room->save();

        return response()->json(['success' => true, 'message' => __('User has been unbanned')]);
    }

    public function getUsers(Request $request)
    {
        $userIds = $request->user_ids;

        $users = User::whereIn('id', array_filter($userIds))
            ->with('profile:user_id,avatar')
            ->get(['id', 'name', 'uid']);

        $users = $users->map(function ($user) {
            $avatar = \App\Support\Avatar::of($user) ?? null;
            $user->avatar_url = getImagePath($avatar);
            return $user;
        });

        return response()->json($users);
    }

    public function updateBasicInfo(Request $request, $id)
    {
        if (!Admin::user()->can('actions-switch' . $this->permission_name) && !Admin::user()->can('*')) abort(403);
        $room = Room::findOrFail($id);

        $room->room_name = $request->room_name;
        $room->room_type = $request->room_type;
        $room->max_admin = $request->max_admin;
        $room->is_popular = $request->has('is_popular');
        $room->is_top = $request->has('is_top');
        $room->is_recommended = $request->has('is_recommended');
        $room->secret_chat = $request->has('secret_chat');

        $room->save();

        return response()->json([
            'success' => true,
            'message' => __('Room updated successfully!')
        ]);
    }
}
