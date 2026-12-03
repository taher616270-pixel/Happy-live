<?php

namespace App\Admin\Controllers;

use App\Admin\Actions\BanUser;
use App\Models\Ban;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;


class BanController extends MainController
{
    use \App\Admin\Actions\Concerns\AnnouncesAfterCommit;
    public $permission_name = 'bans';

    /** Written by screens that no longer exist: shown as history, never enforced from here, never lifted from here. */
    private const LEGACY_TYPES = \App\Support\BanView::LEGACY_TYPES;

    private static function isLegacy($ban): bool
    {
        return in_array($ban->type, self::LEGACY_TYPES, true);
    }

    /**
     * Index interface.
     *
     * @param Content $content
     * @return Content
     */
    public function index(Content $content)
    {
        return  parent::index($content
            ->title(trans('bans'))
            ->body($this->grid()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Ban);
        $grid->disableRowSelector();

        $grid->model()
            ->with([
                'staff:id,name,avatar',
                'user' => fn ($q) => \App\Support\UserPayload::preload($q->select(['id', 'name', \App\Support\Identity\UserNumber::selectColumn(), ...array_filter([app(\App\Contracts\AdminRecordScope::class)->territoryColumn()])]), 'avatar', 'user_card'),
                'liftedByAdmin:id,name',
            ])
            ->tap(fn ($q) => app(\App\Contracts\AdminRecordScope::class)->constrainUsers($q, 'user'))
            // Every ban row, active or not: a lifted or expired ban is history
            // the operator still needs to see (who banned, who lifted, when).
            ->tap(fn ($q) => self::applyFilters($q, request()))
            ->orderByDesc('id');

        $grid->column('name', __('user'))->display(fn () => \Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$u" :href="$href" :uid="$uid" />', ['uid' => $this->uid, 'u' => $this->user, 'href' => $this->user ? admin_url('users/' . $this->user->id) : null]));

        $grid->column('ban_status', __('Status'))->display(fn () => \Illuminate\Support\Facades\Blade::render('<x-panel.ban-status-chip :ban="$ban" />', ['ban' => $this]));

        $grid->column('created_at', __('Banned at'))->display(fn ($at) => $at ? e($this->created_at->format('Y-m-d H:i')) : '-');

        $grid->column('duration', __('duration'))->display(fn () => e(\App\Support\BanView::duration($this)));
        $grid->column('type', __('Type'))->display(function ($type) {
            if ($type === 'restriction' && \App\Support\BanRestrictions::is((string) $this->restriction)) {
                return e(__('Custom ban') . ': ' . \App\Support\BanRestrictions::label((string) $this->restriction));
            }

            $types = [
                'normal' => __('normal'),
                'ip' => __('ip'),
                'device' => __('device'),
            ];

            return $types[$type] ?? '-';
        });

        // ONE reason: the text the operator wrote, in the language he wrote it
        $grid->column('reason', __('reason'))->display(function () {
            $description = (string) $this->reason;
            $limited = mb_substr($description, 0, 40) . (mb_strlen($description) > 40 ? '...' : '');

            return \Illuminate\Support\Facades\Blade::render('<a href="#" data-ban-text="{{ $full }}">{{ $short }}</a>', ['full' => $description, 'short' => $limited]);
        });
        $grid->column('img', trans('image'))->display(fn ($img) => \Illuminate\Support\Facades\Blade::render('<x-panel.evidence-thumb :img="$img" />', ['img' => $img]));

        $grid->column('device_number', __('device_number'))->display(fn ($device) => $device ? e('…' . mb_substr((string) $device, -4)) : '-');

        $grid->column('staff_id', __('staff'))->display(function () {
            if (!$this->staff) return '-';

            return \Illuminate\Support\Facades\Blade::render(
                '<a class="pnl-ucell" href="{{ $href }}"><x-panel.avatar :src="$avatar" :name="$name" /><span><bdi class="pnl-ucell__name">{{ $name }}</bdi><span class="pnl-ucell__ids">{{ $email }}</span></span></a>',
                [
                    'href' => admin_url('auth/users/' . $this->staff->id),
                    'avatar' => ($this->staff->avatar ?? null) ? asset($this->staff->avatar) : null,
                    'name' => (string) ($this->staff->name ?? '-'),
                    'email' => (string) ($this->staff->email ?? '-'),
                ]
            );
        });

        $grid->column('expires_at', __('expire'))->display(function () {
            $endsAt = $this->endsAt();
            if ($endsAt === null) {
                return __('Permanent');
            }

            // A lifted ban ended when it was lifted, not when it was due.
            if ($this->lifted_at !== null || $endsAt->isPast()) {
                return e($endsAt->format('Y-m-d H:i'));
            }

            $diffInMinutes = (int) now()->diffInMinutes($endsAt, false);
            $hours = intdiv($diffInMinutes, 60);
            $minutes = $diffInMinutes % 60;

            if ($hours >= 1) {
                return "{$hours}h:{$minutes}m";
            }

            return "{$minutes}" . ' ' . __('minute');
        });

        if (Admin::user()->can('delete-' . $this->permission_name) || Admin::user()->can('*')) {
            $grid->column('delete', __('Lift ban'))->display(function () {
                if (self::isLegacy($this) || $this->lifted_at !== null || ($this->endsAt() !== null && $this->endsAt()->isPast())) {
                    return '-';
                }

                return \Illuminate\Support\Facades\Blade::render(
                    '<x-panel.button variant="danger" size="sm" icon="fa fa-unlock" data-ban-lift="1" :data-user-id="$userId" :data-uid="$uid" :data-type="$type" :data-restriction="$restriction">{{ __(\'Lift ban\') }}</x-panel.button>',
                    ['userId' => (string) $this->user_id, 'uid' => (string) $this->uid, 'type' => (string) $this->type, 'restriction' => (string) $this->restriction]
                );
            });
        }
        $grid->disableExport();
        $grid->disableRowSelector();
        $grid->disableActions();
        $grid->disableCreateButton();

        // the list's search and filters are the panel's one bar (<x-panel.find>): the search field and the Type / Status / From / To fields below.
        // applyFilters() reads them from the request itself (they are not columns of the table), so the filters are marked ignore.
        $grid->quickSearch(fn () => null)->placeholder(__('Search by name or ID'));
        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->equal('ban_kind', __('Type'))->ignore()->select(['normal' => __('Account ban'), 'device' => __('Device ban')] + \App\Support\BanRestrictions::labels());
            $filter->equal('ban_status', __('Status'))->ignore()->select(['active' => __('Active'), 'expired' => __('Expired'), 'lifted' => __('Lifted'), 'legacy' => __('Legacy')]);
            $filter->equal('from', __('From'))->ignore()->date();
            $filter->equal('to', __('To'))->ignore()->date();
        });
        \App\Admin\Grid\KitDialogs::set($grid, view('admin.bans.dialogs', ['liftUrl' => admin_url('custom-delete-ban')])->render());

        if (Admin::user()->can('create-' . $this->permission_name) || Admin::user()->can('*')) {
            \App\Admin\Grid\KitCreate::set($grid, \Illuminate\Support\Facades\Blade::render(
                '<x-panel.ban-drawer :lookup-url="$lookup" :submit-url="$submit" :action-class="$action" />',
                ['lookup' => admin_url('bans/lookup'), 'submit' => admin_url('_handle_action_'), 'action' => str_replace('\\', '_', BanUser::class)]
            ));
        }

        return $grid;
    }

    /**
     * The list's filters. Reads the request itself (the bar's fields are not columns of the table):
     * __search__ (or the older q: name / user id / uid), ban_status, ban_kind, from, to; the older
     * uid / user_id links still work.
     */
    private static function applyFilters($query, Request $request)
    {
        $q = trim((string) (is_string($request->query('__search__')) && $request->query('__search__') !== '' ? $request->query('__search__') : (is_string($request->query('q')) ? $request->query('q') : '')));
        $uid = trim((string) $request->query('uid', ''));
        $userId = trim((string) $request->query('user_id', ''));
        $status = (string) $request->query('ban_status', '');
        $kind = (string) $request->query('ban_kind', '');

        $query->when($uid !== '', fn ($w) => $w->where('uid', $uid))
            ->when($userId !== '' && ctype_digit($userId), fn ($w) => $w->where('user_id', (int) $userId))
            ->when($q !== '', function ($w) use ($q) {
                $like = addcslashes($q, '%_\\') . '%';
                $w->where(function ($w) use ($q, $like) {
                    $w->where('uid', $q)
                        ->when(ctype_digit($q), fn ($w) => $w->orWhere('user_id', (int) $q))
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere(fn ($n) => \App\Support\Identity\UserNumber::exact($n, $q)));
                });
            });

        match ($status) {
            'active' => $query->whereNotIn('type', self::LEGACY_TYPES)->active(),
            'lifted' => $query->whereNotIn('type', self::LEGACY_TYPES)->whereNotNull('lifted_at'),
            'expired' => $query->whereNotIn('type', self::LEGACY_TYPES)->whereNull('lifted_at')->whereNot(fn ($w) => $w->active()),
            'legacy' => $query->whereIn('type', self::LEGACY_TYPES),
            default => null,
        };

        if ($kind === 'normal' || $kind === 'device') {
            $query->where('type', $kind);
        } elseif (\App\Support\BanRestrictions::is($kind)) {
            $query->where('type', 'restriction')->where('restriction', $kind);
        }

        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $date = (string) $request->query($key, '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false) {
                $query->where('created_at', $op, $key === 'from' ? $date . ' 00:00:00' : $date . ' 23:59:59');
            }
        }

        return $query;
    }

    /** User search for the ban form: name / id / uid, inside the operator's areas. */
    public function lookupUser(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('create-' . $this->permission_name);
        }

        $q = trim(is_string($request->query('q')) ? $request->query('q') : '');
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $like = addcslashes($q, '%_\\') . '%';

        $users = \App\Models\User::query()
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))
            ->tap(fn ($w) => app(\App\Contracts\AdminRecordScope::class)->constrainUsers($w))
            ->where(function ($w) use ($q, $like) {
                $w->where(\App\Support\Identity\UserNumber::column(), $q)->orWhere('name', 'like', $like)
                    ->when(ctype_digit($q), fn ($w) => $w->orWhere('id', (int) $q))
                    ->orWhereIn('id', \App\Support\Identity\IdentityMethods::resolve($q));
            })
            ->limit(8)
            ->get(['id', 'name', \App\Support\Identity\UserNumber::selectColumn()]);

        // by the small id; a row written before bans.user_id was filled is counted for the user whose uid it names
        $byUid = $users->pluck('id', 'uid');
        $active = Ban::query()->where(fn ($w) => $w->whereIn('user_id', $users->pluck('id'))
                ->orWhere(fn ($old) => $old->whereNull('user_id')->whereIn('uid', $users->pluck('uid')->filter())))
            ->active()->whereNotIn('type', self::LEGACY_TYPES)->get(['user_id', 'uid'])
            ->countBy(fn ($ban) => (int) ($ban->user_id ?? $byUid[$ban->uid] ?? 0));

        return response()->json(['data' => $users->map(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'uid' => $u->uid,
            'avatar' => getImagePath(\App\Support\Avatar::of($u)),
            'active_bans' => (int) ($active[$u->id] ?? 0),
        ])->all()]);
    }

    public function deleteBan(Request $request)
    {
        // Platform panel staff only, the same rule as applying a ban (BanUser::authorize): a portal account that holds
        // delete-bans is refused.
        $staff = Admin::user();
        if (! $staff || ! \App\Http\Middleware\AuthenticateWeb::panelOwnsType('admin', $staff->type)) {
            abort(403);
        }

        if (!Admin::user()->can('*')) {
            Permission::check('delete-' . $this->permission_name);
        }

        // ban_type_id and restriction are NULL on panel bans (a full ban has
        // neither, a custom ban only a restriction), so both are optional and
        // matched as NULL when absent.
        $data = $request->validate([
            // the small id of the account (every row of the panel carries it); a row from before it was filled sends its uid
            'user_id' => 'nullable|integer|min:1|required_without:uid',
            'uid' => 'nullable|string|required_without:user_id',
            'type' => 'required|string',
            'ban_type_id' => 'nullable|integer',
            'restriction' => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\BanRestrictions::keys())],
            'reason' => 'nullable|string|max:255',
        ]);

        // Lifted, not deleted: the row keeps who banned and who lifted.
        // Scoped to the operator's area. A row that sends only a uid (written before bans.user_id was filled) is resolved to the account
        // it names and lifted by that account's small id; only when nobody holds the uid any more is the stored text matched.
        $target = isset($data['user_id'])
            ? \App\Models\User::query()->find((int) $data['user_id'])
            : \App\Models\User::query()->where(\App\Support\Identity\UserNumber::column(), $data['uid'])->first();
        $query = Ban::query()
            ->when(
                isset($data['user_id']) || $target !== null,
                fn ($q) => $q->ofAccount(isset($data['user_id']) ? (int) $data['user_id'] : $target->id, $target?->uid),
                fn ($q) => $q->where('uid', $data['uid'])
            )
            ->where('type', $data['type'])
            ->when($data['ban_type_id'] ?? null, fn ($q, $id) => $q->where('ban_type_id', $id), fn ($q) => $q->whereNull('ban_type_id'))
            ->when($data['restriction'] ?? null, fn ($q, $restriction) => $q->where('restriction', $restriction), fn ($q) => $q->whereNull('restriction'))
            ->tap(fn ($q) => app(\App\Contracts\AdminRecordScope::class)->constrainUsers($q, 'user'));

        $query->whereNotIn('type', self::LEGACY_TYPES);
        $userId = (int) ($target?->id ?? (clone $query)->value('user_id'));

        $lifted = \App\Domain\Services\BanLifter::lift($query, Admin::user()->id, $data['reason'] ?? null);
        \App\Services\BanGuard::invalidate($target ?? ($data['uid'] ?? null));

        if ($lifted['count'] > 0) {
            $this->announceAfterCommit('ban lifted', ['user_id' => $userId], fn () => \App\Domain\Services\BanLifter::notify($userId, $lifted));

            return response()->json(['status' => true, 'lifted' => $lifted['count']]);
        }

        return response()->json(['status' => false, 'message' => __('No active ban to lift')]);
    }
}
