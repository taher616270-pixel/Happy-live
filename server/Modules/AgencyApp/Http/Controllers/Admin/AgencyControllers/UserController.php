<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\AgencyControllers;

use Encore\Admin\Auth\Permission;
use App\Models\User;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Widgets\Tab;
use Encore\Admin\Layout\Content;
use App\Admin\Controllers\MainController;
use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyUserPortalTrait;
use Modules\AgencyApp\Traits\ManagesPortalHostCrud;
use App\Admin\Presenters\UserPresenter;
use Modules\AgencyApp\Actions\ChangeAgencyAction;
use Modules\AgencyApp\Actions\KickOfAgencyAction;

/**
 * The admin-wide "hosts" screen. Same screen as
 * Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController and
 * Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController - unified onto
 * the same two traits those already share (ManagesPortalHostCrud for the CRUD
 * wrapper, AgencyUserPortalTrait for grid/form) rather than a third
 * independent copy (#233, docs/PORTAL-UNIFICATION.md §10).
 *
 * index() stays here rather than in the shared CRUD trait: it renders a
 * second tab (join/leave history) neither portal has, and the trait's
 * index() has no hook to add one without changing the portals' screen too.
 *
 * The admin portal is unrestricted by tenancy (Common::filteredAreaIds()
 * returns [] unless the operator is previewing a specific country/region),
 * so the portal hooks below apply that same platform-wide scope helper
 * instead of the country/region single-value predicate Country/Region use -
 * that difference in scope is the real one this trait was built to keep
 * separate, not something to unify away.
 */
class UserController extends MainController
{
    use ManagesPortalHostCrud;
    use AgencyUserPortalTrait;

    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title;
    public $permission_name = 'hosts';

    public function __construct()
    {
        $this->title = 'Hosts';
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    public function index(Content $content)
    {
        // One page, two tabs (owner 2026-08-10): the live hosts roster (with its
        // actions) and the join/leave history log — previously a separate page
        // that only duplicated the sidebar and left
        // empty screens. Merged here with no loss of function: the roster keeps
        // every action/filter, the log becomes a tab beside it. Each grid is
        // named so its pagination/filter/export query params never collide.
        // Render each grid to HTML before handing it to the Tab widget: the tab
        // blade only special-cases Renderable, and Grid is neither Renderable nor
        // Stringable, so a raw Grid would not render inside a tab (unlike a Column,
        // which special-cases Grid). Grid::render() returns the finished HTML.
        $tab = new Tab();
        // Fixed tab ids: Tab::add() falls back to mt_rand(), whose digit count changes from one request to the next, so the page's size
        // wobbled by a byte or two on every render (and AdminPagesDoNotGrowAcrossRequestsTest read that as a leak).
        $tab->add(__($this->title), $this->grid()->render(), false, 'agency-users-roster');
        $tab->add(__('Join History'), $this->joinLogGrid()->render(), false, 'agency-users-join-history');

        return parent::index($content
            ->title(__($this->title))
            ->row(function ($row) use ($tab) {
                $row->column(12, $tab);
            })->row(view('admin.same_device_users_modal', ['urlTemplate' => url('admin/users/{id}/same-device-users-table')])));
    }

    /**
     * Join/leave history log (formerly the standalone "Joined Users" page). Read
     * only audit rows from users_joined_agencies, country-scoped through the host
     * so a scoped manager only sees their own countries' history. Kept as a tab on
     * the Hosts page rather than a duplicate sidebar entry.
     */
    protected function joinLogGrid()
    {
        $grid = new Grid(new UsersJoinedAgency());
        $grid->setName('join_log');

        $countryID = Common::filteredAreaIds();

        $grid->model()
            ->when($countryID, fn ($q) => $q->whereHas('user', fn ($u) => $u->whereIn('country_id', $countryID)))
            ->with(['user.profile', 'agency'])
            ->orderByDesc('id');

        $grid->filter(function ($filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('agency_id', __('agency'))->select(\Modules\AgencyApp\Support\AgencyFilterOptions::plain());
            });

            $filter->column(1 / 2, function ($filter) {
                // Read $this->input (the framework-injected, de-prefixed value)
                // instead of request(): with setName('join_log') the field is
                // submitted as `join_log_join_date`, so request('join_date') is
                // always null and the filter would silently no-op.
                $filter->where(function ($query) {
                    $date = $this->input;
                    if ($date) {
                        $converted = \App\Helpers\UserCommon::convertArabicNumbers($date);
                        try {
                            $parsedDate = \Carbon\Carbon::parse($converted)->toDateString();
                            $query->whereDate('join_date', $parsedDate);
                        } catch (\Exception $e) {
                            // ignore an unparseable date filter
                        }
                    }
                }, __('Join date'), 'join_date')->date();
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('type', __('Joined as'))->select([
                    UsersJoinedAgency::JOINED_AS_OWNER  => __('Joined as owner'),
                    UsersJoinedAgency::JOINED_AS_MEMBER => __('Joined as member'),
                ]);
            });
        });

        $grid->column('id', __('Id'));

        $grid->column('user.name', __('User'))->display(function ($name) {
            if (!$this->user) {
                return "<span>Unknown</span>";
            }
            $uid = e(@$this->user->uid);
            $path = \App\Support\Avatar::of($this->user);
            $defaultImage = asset('images/businessman-icon.jpg');
            $url = getImagePath($path) ?? $defaultImage;
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $image = handleShowImageWithTypes($this->user->id, $url, 40, 40);

            $name = e($name);
            return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    $image
                    <div>
                        <strong>$name</strong><br>
                        <span style='color: var(--text-muted); font-size: smaller;'>UID: $uid</span>
                    </div>
                </div>
            ";
        });

        $grid->column('agency.name', __('Agency'))->display(function ($name) {
            if (!$this->agency) {
                return "<span>Unknown</span>";
            }
            $path = @$this->agency->img;
            $id = $this->agency->id;
            $defaultImage = asset('images/icon-agency.jpg');
            $url = getImagePath($path) ?? $defaultImage;
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $url = e($url);
            $name = e($name);
            return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    <img src='{$url}' alt='agency' style='width: 40px; height: 40px; object-fit: cover; border-radius: 4px;'>
                    <span>{$name}</span>
                    <span>id: $id</span>
                </div>
            ";
        });

        // Owner 2026-09-01: the column was written correctly all along and read
        // by nothing. Shown here so the history answers "was this person the
        // owner then?" on its own, instead of being inferred from who owns the
        // agency today -- which is wrong for every row after a handover.
        $grid->column('type', __('Joined as'))->display(function () {
            // the panel's colour roles (owner: no fixed colour anywhere)
            $pc = \App\Support\PanelColors::resolved()['light'];
            $colour = match ((int) $this->type) {
                UsersJoinedAgency::JOINED_AS_OWNER  => $pc['primary'],
                UsersJoinedAgency::JOINED_AS_MEMBER => $pc['info'],
                default                             => $pc['text_secondary'],
            };

            return "<span style='color:{$colour}; font-weight:600;'>"
                . e($this->joinedAsLabel())
                . '</span>';
        });

        $grid->column('status', __('status'))->display(fn ($status) => __((string) $status));
        $grid->column('join_date', __('Join date'));
        $grid->column('leave_date', __('Leave date'));

        $grid->disableActions();
        $grid->disableCreateButton();
        $grid->disableRowSelector();
        // Export is driven by a page-global `_export_` param; with two grids on one
        // page only the roster (rendered first) should own it. The log never had an
        // export button as a standalone page, so keep it off here too.
        $grid->disableExport();

        return $grid;
    }

    // ------------------------------------------------------------- portal hooks

    /**
     * Admin-wide scope: whatever countries this operator's session grants
     * (all of them, unless previewing a country/region). Same account-takeover
     * guard Country/Region carry on their own authorizeUser(): confirms the id
     * is actually a host in scope before show()/edit()/update() touch it.
     */
    protected function authorizeUser($id): void
    {
        $countryID = Common::filteredAreaIds();

        $inScope = User::where('id', $id)
            ->where('is_host', 1)
            ->when($countryID, fn ($q) => $q->whereIn('country_id', $countryID))
            ->exists();

        if (!$inScope) {
            abort(404, __('User not found'));
        }
    }

    protected function constrainHostsToPortal($query): void
    {
        $countryID = Common::filteredAreaIds();

        $query->when($countryID, fn ($q) => $q->whereIn('country_id', $countryID));
    }

    /**
     * Security review 2026-09-29 (#233): this used to be the country portal's
     * own profile route, `country/users/profile/{id}` - a leftover from
     * before this trait existed. `admin.users.show` is the platform-wide user
     * profile route (App\Admin\Controllers\UserController::show()), the same
     * one UserPresenter::adminUserCard()'s own fallback resolves to for a
     * plain admin session.
     */
    protected function portalUserProfileUrl($id): string
    {
        return route('admin.users.show', ['user' => $id]);
    }

    /**
     * Security review 2026-09-29 (#233): `agency.profile` is not a route name
     * anywhere - only the portal-prefixed ones are (admin./country./region./
     * bd.). Every unprefixed use of it 500'd inside laravel-admin's own
     * exception handling, which renders as a 200 with an in-page "Route
     * [agency.profile] not defined" box and no rows. AgencyCardPresenter
     * uses admin.agency.profile for the exact same link elsewhere on this
     * screen (the agency_id column); this is that route.
     */
    protected function portalAgencyProfileUrl($id): string
    {
        return route('admin.agency.profile', ['id' => $id]);
    }

    protected function portalSameDeviceUsersUrlPrefix(): string
    {
        return '/admin/users/';
    }

    protected function applyHostCountryField(Form $form): void
    {
        $form->select('country_id', trans('country'))->options(function () {
            $ops       = [null => __('no country')];
            $catalog = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class);
            foreach ($catalog->enabled() as $country) {
                $ops[$country->id] = $catalog->nameOf($country);
            }
            return $ops;
        });
    }

    /**
     * Security review 2026-09-29 (#233): the trait's default (export off,
     * edit/delete both closed) replaced this platform-wide roster's real
     * action surface with the country/region-only default. Restored verbatim
     * from origin/main:739-766 - six actions, each behind its own permission
     * slug, delete gated the same way. Edit and export are NOT disabled here
     * (this admin console leaves them on, unlike the country/region hosts
     * screen).
     */
    protected function configureHostRowActions($grid): void
    {
        $permission = $this->permission_name;

        $grid->actions(function ($actions) use ($permission) {
            $model = $actions->row;

            // the buttons features add to a user row (the games' "can play", the invitation switch...), each behind its own grant
            \App\Admin\Support\UserRowActions::apply($actions, $model, $permission, Admin::user());
            if ($model->agency_id >= 1 && (Admin::user()->can('kick-agency-switch-' . $permission) || Admin::user()->can('*'))) {
                $actions->add(new KickOfAgencyAction());
            }
            if ($model->agency_id >= 1 && (Admin::user()->can('chang-agency-switch-' . $permission) || Admin::user()->can('*'))) {
                $actions->add(new ChangeAgencyAction($model->id));
            }

            if (! Admin::user()->can('delete-' . $permission) || !Admin::user()->can('*')) {
                $actions->disableDelete();
            }
        });
    }

    /**
     * Security review 2026-09-29 (#233): restores the admin console's own
     * card renderer (UserPresenter::adminUserCard), dropped when this
     * screen moved onto the shared trait's inline HTML. $userProfileUrl is
     * unused here on purpose - adminUserCard()'s own fallback
     * (UserPresenter::adminUserUrl()) already resolves to this same
     * admin/users/{id} URL for a plain admin session.
     */
    protected function hostNameColumnDisplay(callable $userProfileUrl): \Closure
    {

        return function () {
            return app(UserPresenter::class)->adminUserCard($this);
        };
    }
}
