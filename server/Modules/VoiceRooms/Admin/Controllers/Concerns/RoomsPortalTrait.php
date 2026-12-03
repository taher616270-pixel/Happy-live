<?php

namespace Modules\VoiceRooms\Admin\Controllers\Concerns;

use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Modules\VoiceRooms\Entities\RoomCategory;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Collection;
use App\Admin\Presenters\UserPresenter;
use Illuminate\Support\Facades\Cache;
use Encore\Admin\Controllers\HasResourceActions;
use App\Admin\Controllers\Concerns\PortalScopedReads;

/**
 * The rooms grid/show/form pipeline shared by the region and country
 * portals. Region and Country were 96.8% identical byte-for-byte before this
 * extraction - the remaining 3.2% was the country-scope predicate (region
 * sees every country in its area, country sees only its own) plus drift that
 * had accumulated because there was no single place to fix it: the region
 * copy was missing the eager-loaded microphones.user.profile relation the
 * grid's microphone column reads (N+1 on every page load), missing the
 * ?? 4 fallback for max_room_admin, and linked the owner card through
 * $this->id inside the room_name display closure - the ROOM id, not the
 * OWNER id, sent every "room owner" click on the region portal to the wrong
 * profile. All three are fixed here, once, for both portals.
 *
 * Host classes supply exactly three hooks: which owners' rooms a lookup or
 * the grid may see, and where the room-name cell links to. Nothing else is
 * meant to differ between the two portals - if it needs to, that is a fourth
 * hook, not a copy of this trait.
 *
 * Owner decision 2026-09-29 (#344): a region manager only writes its OWN
 * accounts now - rooms are view-only for region. roomsPortalIsReadOnly()
 * (false by default) is the minimal additive hook, same shape as
 * BdPortalTrait::bdPortalIsReadOnly(). Shared with LiveRoomsPortalTrait,
 * which carries its own copy since it is a separate trait on a separate
 * controller (both back the same 'rooms' permission slug).
 */
trait RoomsPortalTrait
{
    use HasResourceActions;
    use RoomProfileTrait;
    use RoomsQueryPipelineTrait;
    use PortalScopedReads;
    use ConstrainsRoomsToPortal;

    protected function roomsPortalIsReadOnly(): bool
    {
        return false;
    }

    /** The platform admin's screen (create button, batch delete, the extras only it has). */
    protected function roomsScreenIsAdmin(): bool
    {
        return false;
    }

    /** Anything the host adds to the grid after the shared pipeline built it. */
    protected function decorateRoomsGrid(Grid $grid): void
    {
    }

    protected function scopeRoomsGrid($query): void
    {
        $query->audio();
    }

    protected function denyRoomsPortalWriteWhenReadOnly(): void
    {
        if ($this->roomsPortalIsReadOnly()) {
            abort(403, trans('admin.deny'));
        }
    }

    public function store()
    {
        $this->denyRoomsPortalWriteWhenReadOnly();

        return parent::store();
    }

    /** Rows the host adds above the grid (the admin's actions box). */
    protected function roomsIndexExtras(Content $content): Content
    {
        return $content;
    }

    public function index(Content $content)
    {
        $content = $this->roomsIndexExtras($content->title(trans('Rooms')));

        $grid = $this->grid();
        $content = $content->body($grid);

        return parent::index($content);
    }

    /**
     * A portal manager may only act on rooms whose owner is inside their own
     * tenancy - the same scope the grid already applies via
     * constrainGridToPortalCountries(). 404 rather than 403 so the existence
     * of another tenancy's room is not disclosed. Same shape as
     * LiveRoomsPortalTrait::authorizeRoomForPortal().
     */
    protected function authorizeRoomForPortal($id): void
    {
        \App\Support\BatchIds::each($id, function ($one) {
            $inScope = $this->constrainRoomsToPortal(Room::where('id', $one))->exists();

            if (!$inScope) {
                abort(404, __('Room not found'));
            }
        });
    }

    public function show($id, Content $content)
    {
        return $this->showRoomProfile($id, $content);
    }

    /**
     * Edit interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function edit($id, Content $content)
    {
        $this->denyRoomsPortalWriteWhenReadOnly();
        $this->authorizeRoomForPortal($id);

        return parent::edit($id, $content
            ->title(trans('Rooms'))
            ->body($this->form()->edit($id)));
    }

    public function update($id)
    {
        $this->denyRoomsPortalWriteWhenReadOnly();
        $this->authorizeRoomForPortal($id);

        return parent::update($id);
    }

    public function destroy($id)
    {
        // #461: the vendor gets the canonical batch, never the raw string.
        $id = \App\Support\BatchIds::normalize($id);

        $this->denyRoomsPortalWriteWhenReadOnly();
        $this->authorizeRoomForPortal($id);

        return parent::destroy($id);
    }

    /**
     * Create interface.
     *
     * @param Content $content
     * @return Content
     */
    public function create(Content $content)
    {
        $this->denyRoomsPortalWriteWhenReadOnly();

        return parent::create($content
            ->title(trans('Rooms'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Room);
        $filterType = request('filter', 'all');
        $user = auth()->user();

        $grid->header(fn() => $this->buildTabsHeader($filterType));

        $this->setupBaseModel($grid, $user);
        $this->applyFilterType($grid, $filterType, $user);
        $this->breakRoomOrderTies($grid);
        $this->setupFilters($grid);
        $this->defineGridColumns($grid);

        if (!$this->roomsScreenIsAdmin()) {
            $grid->disableRowSelector();
            $grid->disableCreateButton();
        }

        $grid->disableExport();

        $this->extendGrid($grid);
        $this->decorateRoomsGrid($grid);

        return $grid;
    }

    protected function defineGridColumns($grid)
    {
        $grid->disableRowSelector();
        $maxRoomAdmin = Common::getConfig('max_room_admin') ?? 4;
        // Grid column display() closures are rebound to the row model
        // (Closure::bind), so $this inside them is a Room, not this
        // controller. Captured 'use' variables are unaffected by that
        // rebinding, which is why the portal hook is reached through $self.
        $self = $this;

        // Preload users for this page only
        $grid->model()->collection(function (Collection $collection) {
            // collect all microphone user IDs from the current page rows
            $allIds = $collection->flatMap(function ($row) {
                return array_filter(explode(',', (string) $row->microphone));
            })->unique()->values()->all();

            // fetch all needed users once
            $users = collect();
            if (!empty($allIds)) {
                $users = User::select(['id', 'name'])
                    ->with('profile:id,user_id,avatar')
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
        })->sortable();

        $grid->id(__('ID'))->sortable();

        $grid->column('room_name', __('room'))->display(function ($name) use ($self) {
            $path = @$this->room_cover;
            $id = @$this->id;
            $defaultImage = asset("images/room.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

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
            $showUrl = $self->portalRoomShowUrl($id);
            $url = e($url);
            return "
                <a href='{$showUrl}' class='pnl-plain-link'>
                    <div class='pnl-row-c'>
                        <img src='$url' alt='Room Image' class='pnl-img pnl-img--room'>
                        <div>
                            <span class='pnl-pointer'>$name</span><br>
                            <span class='pnl-pointer'>ID: $id</span>
                        </div>
                    </div>
                </a>
            ";
        })->sortable();

        $grid->column('uid', __('room owner'))->display(function ($name) {
            $user = $this->owner;
            if (! $user) {
                return __('No User');
            }

            return app(UserPresenter::class)->adminUserCard($user, withoutLevels: true);
        })->sortable();

        $grid->column('max_admin', __('Max Admin'))->display(function ($maxAdmin) use ($maxRoomAdmin) {
            $adminsCount = is_array($this->admins) ? count($this->admins) : 0;
            return $adminsCount . '/' . ($maxAdmin ?? $maxRoomAdmin);
        })->sortable();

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
                $userUrl = ('users/' . $user->id);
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

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new Room);
        $this->disableFormTools($form);

        $form->display(__('ID'));
        $form->text('numid', __('numid'));
        $form->switch('room_status', __('room status'))->options(Common::getSwitchStates());
        $form->switch('is_top', __('top room (API sort)'))->options(Common::getSwitchStates());
        $form->switch('pin', __('pin'))->options(Common::getSwitchStates());
        $form->text('max_admin', __('max admin'));
        $form->text('room_name', __('room name'));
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
        });
        $form->select('room_type', __('room type'))->options(function () {
            $options = [];
            $cats = RoomCategory::query()->where('enable', 1)->where('parent_id', $this->room_class)->get();
            foreach ($cats as $cat) {
                $options[$cat->id] = $cat->name;
            }
            return $options;
        });
        $form->text('room_welcome', __('room welcome'));
        $form->number('sort_num', __('Sort Num'));

        return $form;
    }

    /**
     * Which owners' rooms a single /rooms/{id} lookup may resolve. Region
     * takes every country in its area; country takes only its own - the
     * mechanical difference the whole three-tree split reduces to.
     */
    // constrainRoomsToPortal() / constrainGridToPortalCountries(): PortalScopedReads (one answer for every portal).

    /**
     * Where the room-name cell links to. The only portal-specific string
     * left in the grid once the owner card stopped needing one of its own.
     */
    abstract protected function portalRoomShowUrl($id): string;
}
