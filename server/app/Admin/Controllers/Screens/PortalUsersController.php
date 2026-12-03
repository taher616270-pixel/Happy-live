<?php

namespace App\Admin\Controllers\Screens;

use App\Admin\Controllers\MainController;
use App\Support\Ids;
use App\Support\Scope\PortalScope;
use App\Traits\AdminTraits\ManagesPortalUserForm;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\App;
use Carbon\Carbon;
use Encore\Admin\Widgets\Table;
use Encore\Admin\Grid;
use Encore\Admin\Facades\Admin;
use App\Models\User;
use App\Helpers\Common;
use App\Admin\Presenters\UserPresenter;

/**
 * The app-users screen of the scoped portals: one class. Every portal page
 * behaves the same, so this class carries what the two UserControllers did twice - the scope of a single record, the writes, the area
 * a created user belongs to - and what a portal still differs in is answered by the feature's subclass (a hook each): whether the screen is read-only
 * (a manager that only writes its own accounts has app users view-only).
 *
 * The portal is a property of the CLASS, not read from the request or the signed-in account: the read-only flag must never depend on who
 * is asking. A subclass that forgets it fails on first use instead of becoming writable.
 */
abstract class PortalUsersController extends MainController
{
    use ManagesPortalUserForm;

    public $permission_name = 'users';

    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title;

    /** The key the owning feature registered its panel under (AuthenticateWeb::registerPortal): set by the feature's subclass. */
    protected string $portalKey;

    public function __construct()
    {
        $this->title = 'Users';
    }

    /** Read-only unless the portal's subclass says it writes (closed by default: a portal that says nothing never writes). */
    protected function userPortalIsReadOnly(): bool
    {
        return true;
    }

    /** A refusal the portal's subclass gives before it draws the create form (the same one its store gives). Default: none. */
    protected function denyCreateFormWhenNoTerritory(): void
    {
    }

    /** Whether a create request must NAME the area even when the scope pins one (the subclass of a multi-area portal says so). */
    protected function creationMustNameArea(): bool
    {
        return false;
    }

    protected function denyUserPortalWriteWhenReadOnly(): void
    {
        if ($this->userPortalIsReadOnly()) {
            abort(403, trans('admin.deny'));
        }
    }

    public function store()
    {
        $this->denyUserPortalWriteWhenReadOnly();

        return parent::store();
    }

    public function create(Content $content)
    {
        // the form of a screen that may not write is not drawn either: it used to be open on a read-only portal while its store was a 403
        $this->denyUserPortalWriteWhenReadOnly();

        // and an account that owns no territory is not given a form whose store is a 403: the same refusal the store gives
        $this->denyCreateFormWhenNoTerritory();

        // MainController::create() hands back an EMPTY page for a screen that overrides create(): the form is drawn here, the way it draws it
        Permission::check('create-' . $this->permission_name);

        return $content
            ->title($this->title())
            ->description($this->description['create'] ?? trans('admin.create'))
            ->body($this->form());
    }

    /**
     * A portal manager may only act on app users inside their own tenancy.
     *
     * The grid, show() and destroy() already scope by this. edit() was commented out (so MainController::edit() ran unscoped, prefilling
     * the form for ANY user id), and update() was never declared at all (so MainController::update() -> HasResourceActions::update() ran
     * $this->form()->update($id) against any user id on the platform). The form (ManagesPortalUserForm::form()) carries a writable
     * password/email/phone, so that was an account takeover of any app user from any portal login. 404 rather than 403 so the existence
     * of another tenancy's user is not disclosed. Same shape as a portal's own space check.
     */
    protected function authorizeUserForPortal($id): void
    {
        PortalScope::current()->authorize('user', $id);
    }

    /**
     * The area a user created through THIS portal belongs to, from the SCOPE: an area-bound account writes into its own area (a
     * forged one is a 403, like a sub account's), an account holding several areas into one of its own areas - the one the request names - and an
     * account that owns no area writes nowhere: 403, where the form used to stamp a
     * NULL area on an orphan no portal could list again.
     */
    protected function portalUserCreationAreaId()
    {
        $raw = request(app(\App\Contracts\AdminRecordScope::class)->territoryColumn() ?? '');

        // a multi-area portal that happens to span ONE area is not "bound" to it the way a single-area account is: its request
        // must still name the area (the scope pins only an area-bound account), as it always did
        if ($this->creationMustNameArea() && Ids::isNone($raw)) {
            abort(403, __('not allowed'));
        }

        return PortalScope::current()->validatedAreaId($raw);
    }

    public function edit($id, Content $content)
    {
        $this->denyUserPortalWriteWhenReadOnly();
        $this->authorizeUserForPortal($id);

        return parent::edit($id, $content
            ->title(__($this->title))
            ->body($this->form()->edit($id)));
    }

    public function update($id)
    {
        $this->denyUserPortalWriteWhenReadOnly();
        $this->authorizeUserForPortal($id);

        return parent::update($id);
    }

    /**
     * An app user is never deleted from a portal: there is no route for it (OnlyPlatformAdminDeletesUserAccountsTest pins that), and this
     * method exists only so that a route added by mistake cannot land on the inherited delete, which the vendor runs on whatever id it is
     * given. It answers what the missing route answers.
     */
    public function destroy($id)
    {
        abort(404);
    }

    /**
     * The profile of an app user. A profile needs show-users on both portals (a 403, through abort() so that it can be answered and
     * tested - Permission::check() exits the process inside Pjax); the permission is judged before the scope, as on every write.
     * The page is the kit's profile header over the tabs of App\Admin\Support\PortalProfile, and draws only the active tab: the features'
     * tabs read their own data when they are drawn, the protected tabs only the user the
     * scope has just authorized.
     */
    public function show($id, Content $content)
    {
        if ($renamed = \App\Admin\Support\ProfileTabs::renamedTo(request('tab'))) { // a tab a feature renamed: an old bookmark lands on the new one (a blank page otherwise)
            return redirect()->to(request()->fullUrlWithQuery(['tab' => $renamed]));
        }
        $this->authorizeProfile($id);
        $user = User::query()->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))->findOrFail($id);

        // the portal this page is drawn in: the tabs' bodies read it (ProfileTabs::portalData), so a link out to another user / entity profile
        // stays on this portal and is not guessed from the request at render time
        request()->attributes->set('portal', $this->portalKey);

        session(['back_url' => url()->previous()]);

        return $content
            ->title(__('user profile'))
            ->view($this->profileView(), ['user' => $user, 'profilePortalPrefix' => $this->portalKey]);
    }

    /**
     * Who may open this profile. Default: an actor holding show-users, and a user inside the scope. A portal whose profile route is not a
     * resource route (and so never asked for show-users) says so by overriding this: the scope is then its whole gate.
     */
    protected function authorizeProfile($id): void
    {
        $actor = Admin::user();
        abort_unless($actor && ($actor->can('*') || $actor->can('show-' . $this->permission_name)), 403, trans('admin.deny'));

        PortalScope::current()->authorize('user', $id);
    }

    /** the view of the profile page; a portal with its own page says so by overriding this */
    protected function profileView(): string
    {
        return 'super_user_profile';
    }

    public function index(Content $content)
    {
        $content = $content->title(__($this->title));

        $content = $content->row(function ($row) {
            $row->column(12, $this->grid());
        })->row(view('admin.same_device_users_modal', ['urlTemplate' => url($this->portalKey . '/users/{id}/same-device-users-table')]));

        return parent::index($content);
    }

    protected function grid()
    {
        $grid = new Grid(new User());
        // PortalScope, not where(area column, own): a manager with area column 0 / null reaches nobody, not the area-0 users
        $scope = PortalScope::current();
        $scope->constrain($grid->model());

        $grid->model()
            ->select(['id', 'name', 'device_token', \App\Support\Identity\UserNumber::selectColumn(), 'huawei_version', 'android_version', 'ios_version'])
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar', 'user_card'))
            ->with('userSetting')->withCount(['sameDeviceUsers' => fn ($q) => $scope->constrain($q)]);   // the count the button shows is the list the modal opens

        if (request()->signups == 'today') {
            $grid->model()->whereDate('created_at', today());
        }

        if (request()->signups == 'week') {
            $grid->model()->whereBetween('created_at', [now()->startOfWeek(\App\helper\TimeHelper::startOfWeekConst()), now()->endOfWeek(\App\helper\TimeHelper::endOfWeekConst())]);
        }

        if (request()->signups == 'month') {
            $grid->model()->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
        }

        // the narrowing the installed features bring to this list (who sent messages...): none installed, the list is whole
        app(\App\Admin\Support\UserGridScopes::class)->apply($grid->model(), request(), 'portal-users');

        // every list has a defined order: the newest first, unless the credit list asks for the richest first. A sort a column asks for
        // (?_sort=) replaces it - the grid drops the default order the moment it is given one.
        if (request()->online == 1) {
            \App\Support\OnlineNow::apply($grid->model(), 'users')->orderByDesc('id');
        } else {
            $grid->model()->orderByDesc('id');
        }
        $grid->quickSearch(\App\Admin\Support\UserSearch::quick())->placeholder(\App\Admin\Support\UserSearch::placeholder());
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();

            $filter->column(1 / 2, function ($filter) {
                $filter->column(1 / 2, function ($filter) {
                    app(\App\Admin\Support\UserGridFilters::class)->apply($filter, 'portal-users');
                });
            });
        });
        $grid->column('id', __('Id'))->sortable();
        // the columns the installed features draw in front of the name (none installed: none)
        \App\Admin\Support\UserGridColumns::applyBefore($grid, 'portal-users', \Encore\Admin\Facades\Admin::user(), 'name');

        $profileUrl = fn ($id) => portal_url($this->portalKey, "users/profile/{$id}");

        $grid->column('name', __('Name'))
            ->display(function ($name) use ($profileUrl) {
                $user = $this;
                if (! $user) {
                    return __('No User');
                }
                return app(UserPresenter::class)->adminUserCard($user, false, $profileUrl($user->id));
            })->sortable();

        // the columns the installed features add to this list, right after the name (none installed: none)
        \App\Admin\Support\UserGridColumns::applyAfter($grid, 'portal-users', \Encore\Admin\Facades\Admin::user(), 'name');
        $grid->column('custom_button2', __('Number of Accounts'))->display(function () {
            $count = $this->same_device_users_count;
            return "<button class='pnl-btn pnl-btn--primary pnl-btn--sm show-same-device-modal' data-user-id='{$this->id}'>$count</button>";
        });

        $grid->column('versions', __('versions'))->modal(__('versions'), function () {
            $data = [
                ['iOS',     $this->ios_version],
                ['Huawei',  $this->huawei_version],
                ['Android', $this->android_version],
            ];

            return new Table([__('Name'), __('Version')], $data);
        });

        $grid->disableActions();

        // users are created by the app: no create button on either portal (a read-only portal has none anyway)
        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableRowSelector();

        return $grid;
    }

    public function ajaxSameDeviceUsersTable($id)
    {
        // Same gate as index(): this is the users grid's modal, reached directly.
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        $scope = \App\Support\Scope\PortalScope::current();
        $scope->authorize('user', $id);

        // The requested user was scoped, the accounts listed were not: every user
        // on the platform sharing the device token, other areas included.
        $user = User::with(['sameDeviceUsers' => fn ($q) => $scope->constrain($q)->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))])
            ->findOrFail($id);
        $users = $user->sameDeviceUsers;

        $rows = $users->map(function ($user) {
            $url = getImagePath(\App\Support\Avatar::of($user));
            $shownName = \App\Support\Identity\UserName::of($user);
            // no picture: the first letter of the name, never an empty picture
            $image = ($url !== null && isImageExists($url))
                ? handleShowImageWithTypes($user->id, $url, 40, 40)
                : adminAvatarTag(null, $shownName, null, '', 'width:40px;height:40px');

            $nameColumn = "
            <div class='pnl-row-c'>
                $image
                <div>
                     <a class='pnl-plain-link pnl-row-c'>
                        <span cursor: pointer;'>" . e($shownName) . "</span>
                    </a>
                    <span class='pnl-t-muted pnl-small'><bdi dir=\"auto\">ID: <bdi dir=\"ltr\">" . e($user->uid) . "</bdi></bdi></span>
                </div>
            </div>
        ";

            return ['name' => $nameColumn] + \App\Admin\Support\UserPeerCells::cells($user) + [
                'createdAt' => $user->created_at,
            ];
        });

        $table = new Table(array_merge([__('Name')], \App\Admin\Support\UserPeerCells::headers(), [__('created_at')]), $rows->toArray());
        // Return just table's HTML (your AJAX will inject this)
        return $table->render();
    }
}