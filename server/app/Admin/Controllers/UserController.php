<?php

namespace App\Admin\Controllers;

use Carbon\Carbon;
use App\Models\User;
use App\Services\SettingsService;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use Illuminate\Validation\Rule;
use Encore\Admin\Layout\Content;
use Encore\Admin\Auth\Permission;
use Illuminate\Support\Facades\DB;
use App\Admin\Presenters\UserPresenter;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redirect;

class UserController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    public $permission_name = 'users';
    public $hiddenColumns = [
        'status',
        'id',
        'email',
        'actions'
    ];
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title;

    public function __construct()
    {
        $this->title = 'Users';
        // the columns the installed features keep out of the export (a private figure ...)
        $this->hiddenColumns = array_merge($this->hiddenColumns, \App\Admin\Support\UserGridColumns::hiddenKeys($this->permission_name));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(__($this->title))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(__($this->title))
            ->body($this->form()));
    }

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-users');
        }

        $content = $content->title(__($this->title));

        return $content->row(function ($row) {
            $row->column(12, $this->grid());
        });
    }

    /**
     * A kit badge (.pnl-badge, docs/PANEL-UI-KIT.md) written as a string: a users-list cell is drawn once per row, and the component would
     * cost a view per badge on the busiest screen of the panel. $inner is markup the caller has already escaped.
     */
    private static function badge(string $tone, string $inner): string
    {
        return '<span class="pnl-badge pnl-badge--' . $tone . '">' . $inner . '</span>';
    }

    protected function grid()
    {
        $grid = new Grid(new User());

        $grid->model()
            ->tap(fn ($q) => app(\App\Contracts\AdminRecordScope::class)->constrainUsers($q))
            ->select(['id', 'name', 'device_token', \App\Support\Identity\UserNumber::selectColumn(), 'huawei_version', 'android_version', 'ios_version', ...array_filter([app(\App\Contracts\AdminRecordScope::class)->territoryColumn()])])
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))
            ->with(['userSetting']);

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
        app(\App\Admin\Support\UserGridScopes::class)->apply($grid->model(), request(), 'users');

        if (request()->online == 1) {
            \App\Support\OnlineNow::apply($grid->model(), 'users');
        } else {
            // after the features' own narrowing / ordering above: it is the tie-break of any order they asked for
            $grid->model()->orderByDesc('id');
        }

        // ─── Quick Search ───
        $grid->quickSearch(\App\Admin\Support\UserSearch::quick())->placeholder(\App\Admin\Support\UserSearch::placeholder());

        // ─── Filters ───
        $grid->filter(function (Grid\Filter $filter) {
            // the base's own: the people it keeps (gender, state, when they signed up, the system they use); the features add theirs after them
            $filter->equal('gender', __('Gender'))->select(['0' => __('female'), '1' => __('male')]);
            $filter->equal('status', __('Status'))->select(['1' => __('Active'), '0' => __('Banned')]);
            $filter->between('created_at', __('Registered'))->date();
            $filter->where(function ($query) {
                $column = ['android' => 'android_version', 'ios' => 'ios_version', 'huawei' => 'huawei_version'][(string) $this->input] ?? null;
                if ($column !== null) {
                    $query->where($column, '>', 0);
                }
            }, __('Platform'), 'platform')->select(['android' => 'Android', 'ios' => 'iOS', 'huawei' => 'Huawei']);
            app(\App\Admin\Support\UserGridFilters::class)->apply($filter, 'users');
        });
        // ─── Columns ───

        \App\Admin\Support\UserGridColumns::applyBefore($grid, $this->permission_name, Admin::user(), 'name');

        // the plain id first, then the photo and the name; the public number a feature adds stays under the name
        $grid->column('id', __('ID'))->display(fn ($id) => '<bdi dir="ltr" class="pnl-num">' . e((string) $id) . '</bdi>')->sortable();

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this, false, null, null, true);
        });

        \App\Admin\Support\UserGridColumns::applyAfter($grid, $this->permission_name, Admin::user(), 'name');

        $grid->column('versions', __('App version (build)'))->display(function () {
            $platforms = array_filter(['Android' => $this->android_version, 'iOS' => $this->ios_version, 'Huawei' => $this->huawei_version], fn ($v) => ! empty($v));

            if ($platforms === []) {
                return '<span class="pnl-dash">—</span>';
            }
            $badges = '';
            foreach ($platforms as $label => $version) {
                $badges .= self::badge('info', e($label) . ' <bdi dir="ltr">' . e((string) $version) . '</bdi>');
            }

            return '<span class="pnl-badges">' . $badges . '</span>';
        });

        // The feature columns come through the UserGridColumns slot; the base only draws its own columns here.
        \App\Admin\Support\UserGridColumns::apply($grid, $this->permission_name, Admin::user());

        $permission = $this->permission_name;

        // ─── Actions ───
        $grid->actions(function ($actions) use ($permission) {
            $model = $actions->row;

            // the buttons the installed features add to a user row each feature's own, each behind its own grant
            \App\Admin\Support\UserRowActions::apply($actions, $model, $permission, Admin::user());
            if (!Admin::user()->can('delete-' . $permission) && !Admin::user()->can('*')) {
                $actions->disableDelete();
            }
            if (!Admin::user()->can('edit-' . $permission) && !Admin::user()->can('*')) {
                $actions->disableEdit();
            }
            if (!Admin::user()->can('show-' . $permission) && !Admin::user()->can('*')) {
                $actions->disableView();
            }
        });

        // the add-user dialog (email, password, name) replaces the form's create button: a user the administrator adds has the base's fields only
        $grid->disableCreateButton();
        if (Admin::user()->can('create-' . $this->permission_name) || Admin::user()->can('*')) {
            \App\Admin\Grid\KitCreate::set($grid, \Illuminate\Support\Facades\Blade::render('<x-panel.button variant="primary" size="sm" icon="fa fa-user-plus" data-modal="add-user-modal">{{ __("Add user") }}</x-panel.button>'));
            \App\Admin\Grid\KitDialogs::set($grid, view('admin.users.add_user', ['addUrl' => admin_url('add-user')])->render());
        }
        $grid->disableExport();
        $grid->disableRowSelector();

        return $grid;
    }

    public function update($id)
    {
        return $this->form()->update($id);
    }

    /** the dialog of the user's page: the edit form of /users/{id}/edit, drawn in a modal and saved by the same update() */
    private function userEditDialog($id): string
    {
        $form = $this->form()->setView('admin.user_edit_dialog')->edit($id);
        $form->builder()->setAction(admin_url('users/' . (int) $id));

        return $form->render();
    }

    public function show($id, Content $content)
    {
        // the base's own facts about the user; what a feature knows about him is drawn by that feature (profile slots and tabs)
        $user = User::query()
            ->select([...\App\Admin\Support\UserProfileData::COLUMNS, \App\Support\Identity\UserNumber::selectColumn()])
            ->selectRaw('(users.password is not null and users.password <> \'\') as has_password')
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar', 'user_card'))
            ->tap(fn ($q) => \App\Admin\Support\ProfileFacts::preload($q, 'profile'))
            ->findOrFail($id);

        // no picture is the base's normal case: the avatar then draws the first letter of the name
        $avatar = \App\Support\Avatar::of($user);
        $avatarUrl = $avatar && isImageExists(getImagePath($avatar)) ? getImagePath($avatar) : null;
        $displayName = (string) $user->name;

        $activeTab = request('tab', 'overview');

        $canEdit = Admin::user() && (Admin::user()->can('edit-' . $this->permission_name) || Admin::user()->can('*'));
        $canBans = Admin::user() && (Admin::user()->can('browse-bans') || Admin::user()->can('*'));
        $profileActiveBans = \App\Admin\Support\UserProfileData::activeBans($user, $canBans) ?? 0;
        $profile = [
            'general' => \App\Admin\Support\UserProfileData::general($user, (bool) $user->has_password),
            'device' => \App\Admin\Support\UserProfileData::device($user, \App\Admin\Support\UserProfileData::currentDevice($user)),
            'history' => $activeTab === 'devices' ? \App\Admin\Support\UserProfileData::history($user) : collect(),
        ];

        // panel_profile_tabs: tabs the features add; only the active one's body is rendered
        $featureTabs = \App\Admin\Support\ProfileTabs::visibleTo(Admin::user());
        $featureTabBody = \App\Admin\Support\ProfileTabs::render((string) $activeTab, $user, request(), Admin::user());

        $editDialog = $canEdit ? $this->userEditDialog($id) : '';

        $data = compact('editDialog', 'user', 'activeTab', 'featureTabs', 'featureTabBody', 'profile', 'profileActiveBans', 'avatarUrl', 'displayName');

        // For AJAX tab requests (not PJAX), return only the rendered view (no admin layout)
        if (request()->ajax() && request()->has('tab') && ! request()->header('X-PJAX')) {
            return view('user_profile', $data)->render();
        }

        return parent::show($id, $content->title(__('user profile'))->view('user_profile', $data));
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new User());
        $this->disableFormTools($form);

        // the one edit form of a user: this page's /users/{id}/edit and the dialog on the user's own page draw this very form (userEditDialog),
        // in the fixed order of UserFormFields::SECTIONS; the fields the installed features add enter at their section (each is its feature's).
        // No "View" button on top of the edit page: it only goes back.
        $form->tools(fn (Form\Tools $tools) => $tools->disableView());
        app(\App\Admin\Support\UserFormFields::class)->layout($form, 'users', [
            'identity' => fn (Form $f) => $f->text('name', __('Name'))->rules('nullable|string|max:200'),
            'contact' => fn (Form $f) => $f->email('email', __('Email'))->attribute('autocomplete', 'off')
                ->rules(['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore(request()->route('user'))]),
            // the box is empty: a blank password changes nothing (Admin\Fields\Password ignores it, User::setPasswordAttribute never rehashes), and neither the hash nor a dummy is printed
            'security' => fn (Form $f) => $f->password('password', __('Password'))->attribute('autocomplete', 'new-password')->blankOnEdit()
                ->help(__('Leave empty to keep the current password'))->rules('nullable|string|max:255')->creationRules('required|string|max:255'),
        ]);

        return $form;
    }

    /** an administrator adds an app user by email and password (App\Admin\Support\AdminCreatesUser): the base's own fields only */
    public function addUser(Request $request, \App\Admin\Support\AdminCreatesUser $creator): \Illuminate\Http\JsonResponse
    {
        if (! Admin::user()->can('create-' . $this->permission_name) && ! Admin::user()->can('*')) {
            abort(403);
        }

        try {
            $user = $creator->create($request->only(['email', 'password', 'name']));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['status' => false, 'errors' => $e->errors()], 422);
        }

        return response()->json(['status' => true, 'id' => $user->id, 'message' => __('The user was added')]);
    }
}
