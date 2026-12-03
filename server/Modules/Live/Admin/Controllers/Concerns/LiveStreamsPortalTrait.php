<?php

namespace Modules\Live\Admin\Controllers\Concerns;

use App\Admin\Controllers\Concerns\PortalScopedReads;
use App\Helpers\Common;
use App\Support\FeatureCalls;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Modules\Live\Models\LiveStream;
use Modules\Live\Models\LiveStreamAdmin;
use Modules\Live\Models\LiveStreamSeat;
use Modules\Live\Support\PanelStreams;

/**
 * The live-rooms screens of the admin, the region and the country panels: the list, the profile of one stream, and the form, over the feature's own
 * table (`f_live__streams`), never the rooms. One trait for the three, so what a stream shows and who may see it is answered once.
 *
 * The list is a kit page (`live::streams.index`): the filters (user, country, `online`, `is_live`) and the tabs read {@see PanelStreams}, the same
 * queries the dashboard cards count with, so the number on a card is the number of rows the list shows after the click. The page takes 30 streams,
 * with the owner and the viewers' count in the page's own queries (never one per row).
 *
 * The scope is the territory of the signed-in account: a region or a country sees the streams whose owner lives in its countries, and another
 * territory's stream is a 404 on the profile, the form and the delete (a batch is checked id by id).
 *
 * permission_name is deliberately NOT unified here. The country portal checks against the seeded 'live-rooms' permission group, region and admin
 * check 'rooms'; each host class keeps its own value. A region manager only writes its own accounts (#344): the streams are view-only for region
 * (roomsPortalIsReadOnly()).
 */
trait LiveStreamsPortalTrait
{
    use HasResourceActions;
    use PortalScopedReads;

    public const PER_PAGE = 30;

    public const TABS = ['all', 'popular', 'last_create', 'hide_room', 'country'];

    protected function roomsPortalIsReadOnly(): bool
    {
        return false;
    }

    /** The platform admin's screen (create button, the owner picker of the form). */
    protected function roomsScreenIsAdmin(): bool
    {
        return false;
    }

    protected function liveStreamsTitle(): string
    {
        return trans('Streams');
    }

    /** Where this screen lives: the base of its resource URLs. */
    abstract protected function streamsUrl(): string;

    /** The page of a user in this panel (the admin's, the country's or the region's), or null when the panel has none: the name is then shown without a link. */
    abstract protected function userUrl(int $id): ?string;

    /** One stream, one whole positive number: `7,9` or `7abc` is not a stream, it is a 404 (a batch is for the delete only). */
    protected function singleStreamId($id): int
    {
        if (! is_string($id) && ! is_int($id) || ! preg_match('/^[1-9][0-9]{0,18}$/', (string) $id)) {
            abort(404, __('Stream not found'));
        }

        return (int) $id;
    }

    /** Which owners' streams a single /live-rooms/{id} lookup may resolve. */
    protected function constrainRoomsToPortal($query)
    {
        return FeatureCalls::call('regions.constrain_rooms', $query, $query);
    }

    /** The same restriction applied to the list's query: streams whose owner lives in a country in scope. */
    protected function constrainGridToPortalCountries($query): void
    {
        FeatureCalls::call('regions.constrain_room_grid', null, $query);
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

    public function index(Content $content)
    {
        Permission::check('browse-' . $this->permission_name);

        $filters = request()->validate([
            'tab' => ['nullable', 'in:' . implode(',', self::TABS)],
            'user' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'integer', 'min:1'],
            'online' => ['nullable', 'in:1'],
            'is_live' => ['nullable', 'in:0,1'],
        ]);
        $tab = $filters['tab'] ?? 'all';

        $streams = $this->listQuery($filters, $tab)->paginate(self::PER_PAGE)->withQueryString();

        $user = \Encore\Admin\Facades\Admin::user();
        $can = fn (string $verb): bool => $user->can('*') || $user->can($verb . '-' . $this->permission_name);

        return $content
            ->title($this->liveStreamsTitle())
            ->view('live::streams.index', [
                'streams' => $streams,
                'filters' => $filters,
                'tab' => $tab,
                'tabs' => self::TABS,
                'base' => $this->streamsUrl(),
                'userUrl' => fn ($id) => $this->userUrl((int) $id),
                'countries' => $this->countryChoices(),
                'canCreate' => $this->roomsScreenIsAdmin() && $can('create'),
                'canEdit' => ! $this->roomsPortalIsReadOnly() && $can('edit'),
                'canDelete' => ! $this->roomsPortalIsReadOnly() && $can('delete'),
            ]);
    }

    /** The streams of the list: the scope of the account, the filters and the tab, the owner and the viewers' count in the same page's queries. */
    protected function listQuery(array $filters, string $tab)
    {
        $query = PanelStreams::withViewerCount(PanelStreams::query()->select('f_live__streams.*'))
            ->with(['owner' => fn ($owner) => $owner->select('id', 'uid', 'name', 'country_id')->with('profile:id,user_id,avatar')]);

        $this->constrainGridToPortalCountries($query);
        PanelStreams::filtered($query, $filters);

        if (($filters['user'] ?? '') !== '') {
            $term = (string) $filters['user'];
            $like = '%' . addcslashes($term, '%_\\') . '%';
            $query->whereHas('owner', fn ($owner) => $owner->where('name', 'like', $like)
                ->orWhereIn('users.id', app(\App\Contracts\DisplayId::class)->userIdsMatching($term))
                ->orWhere('uid', 'like', $like));
        }
        if (! empty($filters['country'])) {
            $query->whereHas('owner', fn ($owner) => $owner->where('country_id', (int) $filters['country']));
        }

        if ($tab === 'last_create') {
            $query->where('f_live__streams.created_at', '>=', now()->subDays(3));
        } elseif ($tab === 'hide_room') {
            $query->whereHas('owner', fn ($owner) => \App\Support\UserExtensions::scopeFor('holdingLivePack')
                ? \App\Support\UserExtensions::applyScope($owner, 'holdingLivePack', 16)
                : $owner->whereRaw('1 = 0'));
        } elseif ($tab === 'popular') {
            $query->orderByDesc('f_live__streams.hot');
        } elseif ($tab === 'country') {
            $query->orderBy(DB::table('users')->select('country_id')->whereColumn('users.id', 'f_live__streams.owner_id'));
        }

        $query->orderByDesc('f_live__streams.pin');

        return $query->orderByDesc('viewers_count')->orderByDesc('f_live__streams.hour_hot')->orderByDesc('f_live__streams.id');
    }

    /** the countries of the country filter, in the language of the panel */
    protected function countryChoices(): array
    {
        return \Modules\Profile\PersonalData\Entities\Country::options();
    }

    /**
     * A portal manager may only act on streams whose owner is inside their own territory - the scope the list already applies. 404 rather than 403,
     * so the existence of another territory's stream is not disclosed.
     */
    protected function authorizeRoomForPortal($id): void
    {
        \App\Support\BatchIds::each($id, function ($one) {
            $inScope = $this->constrainRoomsToPortal(LiveStream::query()->whereKey($one))->exists();

            if (! $inScope) {
                abort(404, __('Stream not found'));
            }
        });
    }

    /** The profile of one stream: what it is, who runs it, who is in it. Read only; no link leaves the live feature. */
    public function show($id, Content $content)
    {
        Permission::check('show-' . $this->permission_name);
        $id = $this->singleStreamId($id);

        $stream = $this->constrainRoomsToPortal(LiveStream::query()->with(['owner' => fn ($owner) => $owner->select('id', 'uid', 'name', 'country_id')->with('profile:id,user_id,avatar')]))
            ->findOrFail($id);

        $admins = LiveStreamAdmin::query()->where('stream_id', $stream->id)
            ->with(['user' => fn ($user) => $user->select('id', 'uid', 'name')->with('profile:id,user_id,avatar')])
            ->orderBy('id')->limit(100)->get();

        $viewers = DB::table('live_session_viewers')->where('room_id', $stream->id)->orderBy('id');
        $viewerCount = (clone $viewers)->count();
        $viewerRows = $viewers->limit(self::PER_PAGE)->get();
        $watchers = \App\Models\User::query()->select('id', 'uid', 'name')->with('profile:id,user_id,avatar')
            ->whereIn('id', $viewerRows->pluck('user_id'))->get()->keyBy('id');

        $seats = LiveStreamSeat::query()->where('stream_id', $stream->id)->whereNotNull('user_id')->where('user_id', '>', 0)
            ->orderBy('position')->limit(50)->get();
        $seated = \App\Models\User::query()->select('id', 'uid', 'name')->with('profile:id,user_id,avatar')
            ->whereIn('id', $seats->pluck('user_id'))->get()->keyBy('id');

        // the gifts sent to this stream: gift_logs.room_id is the stream's id (a stream's id starts above every room's, so the number names one place), 15 to a page
        $gifts = DB::table('gift_logs')->where('room_id', $stream->id)
            ->select('id', 'giftName', 'giftNum', 'giftPrice', 'sender_id', 'receiver_id', 'created_at')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15, ['*'], 'gifts_page')->withQueryString();
        $giftUsers = \App\Models\User::query()->select('id', 'uid', 'name')->with('profile:id,user_id,avatar')
            ->whereIn('id', $gifts->getCollection()->pluck('sender_id')->merge($gifts->getCollection()->pluck('receiver_id'))->unique())->get()->keyBy('id');
        $gifts->setCollection($gifts->getCollection()->map(fn ($gift) => (object) [
            'name' => $gift->giftName,
            'number' => (int) $gift->giftNum,
            'price' => $gift->giftPrice,
            'sender' => $giftUsers->get($gift->sender_id),
            'sender_id' => $gift->sender_id,
            'receiver' => $giftUsers->get($gift->receiver_id),
            'receiver_id' => $gift->receiver_id,
            'at' => $gift->created_at ? \Illuminate\Support\Carbon::parse($gift->created_at) : null,
        ]));

        return $content
            ->title(__('Stream'))
            ->description(__('Stream Details'))
            ->view('live::streams.show', [
                'gifts' => $gifts,
                'stream' => $stream,
                'admins' => $admins,
                'viewerCount' => $viewerCount,
                'viewers' => $viewerRows->map(fn ($row) => (object) ['user' => $watchers->get($row->user_id), 'user_id' => $row->user_id, 'since' => $row->created_at]),
                'seats' => $seats->map(fn ($seat) => (object) ['position' => (int) $seat->position + 1, 'user' => $seated->get($seat->user_id), 'user_id' => $seat->user_id]),
                'base' => $this->streamsUrl(),
                'userUrl' => fn ($id) => $this->userUrl((int) $id),
                'canEdit' => ! $this->roomsPortalIsReadOnly(),
            ]);
    }

    public function edit($id, Content $content)
    {
        $this->denyRoomsPortalWriteWhenReadOnly();
        $id = $this->singleStreamId($id);
        $this->authorizeRoomForPortal($id);

        return parent::edit($id, $content
            ->title(trans('Streams'))
            ->body($this->form()->edit($id)));
    }

    public function update($id)
    {
        $this->denyRoomsPortalWriteWhenReadOnly();
        $id = $this->singleStreamId($id);
        $this->authorizeRoomForPortal($id);

        return parent::update($id);
    }

    /**
     * Delete one stream or a batch (3,4,5): every id is checked against the territory first. The list's delete button posts a form: it comes back to the list;
     * an ajax call gets the answer the vendor gives.
     */
    public function destroy($id)
    {
        // #461: the vendor gets the canonical batch, never the raw string.
        $id = \App\Support\BatchIds::normalize($id);

        $this->denyRoomsPortalWriteWhenReadOnly();
        $this->authorizeRoomForPortal($id);

        $answer = parent::destroy($id);

        return request()->expectsJson() ? $answer : redirect($this->streamsUrl());
    }

    public function create(Content $content)
    {
        $this->denyRoomsPortalWriteWhenReadOnly();

        return parent::create($content
            ->title(trans('Streams'))
            ->body($this->form()));
    }

    /**
     * The form of a stream: what a stream has (the API of the broadcast knows a title, an intro and a cover; the rest is the panel's own switches).
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new LiveStream);
        $this->disableFormTools($form);

        $form->display('id', __('ID'));
        if ($this->roomsScreenIsAdmin()) {
            $form->select('owner_id', __('Stream owner'))->options($this->ownerOptions())->ajax('/api/search/users8', 'id', 'name')->rules('required');
        }
        if ($form->isEditing()) {
            $form->text('numid', __('numid'));
        } else {
            $form->hidden('numid');
        }
        // a stream made here gets its number like one made by the app
        $form->saving(function (Form $form) {
            if (! $form->isEditing() && (string) $form->numid === '') {
                $form->numid = $this->newNumid();
            }
        });
        $form->switch('status', __('Stream status'))->options(Common::getSwitchStates())->default(1);
        $form->switch('is_top', __('Top stream (API sort)'))->options(Common::getSwitchStates());
        $form->switch('pin', __('pin'))->options(Common::getSwitchStates());
        $form->text('title', __('Stream name'))->rules('required|max:100');
        $form->image('cover', __('Stream cover'));
        $form->text('intro', __('Stream description'))->rules('nullable|max:500');

        return $form;
    }

    private function newNumid(): string
    {
        do {
            $numid = (string) random_int(1000000, 9999999);
        } while (LiveStream::query()->where('numid', $numid)->exists());

        return $numid;
    }

    protected function ownerOptions($editing = false)
    {
        return function ($value) {
            $options = [];
            foreach (\App\Models\User::where('id', $value)->get() as $user) {
                $options[$user->id] = $user->uid ?? $user->id . '_' . $user->name;
            }

            return $options;
        };
    }
}
