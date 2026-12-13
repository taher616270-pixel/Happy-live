<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Concerns;

use App\Support\Boundaries;
use Modules\AgencyApp\Actions\ChangeUsersAgencyAction;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use App\Services\AppFeatureService;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Carbon\Carbon;
use Encore\Admin\Actions\Response;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request as req;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\MessageBag;

/**
 * The agencies grid/profile/form pipeline shared by the region and country
 * portals. Region and Country were 94.2% identical byte-for-byte before this
 * extraction, and two of the differences were bugs, not intended variation:
 *
 *  - Country's grid() never called $this->extendGrid($grid), so a country
 *    manager without edit/delete permission on agencies did not get the
 *    hidden-columns/disabled-selector treatment MainController::extendGrid()
 *    applies everywhere else. Restored below.
 *  - Country's destroy() override was commented out, leaving it to fall back
 *    to MainController::destroy() - permission-checked but NOT scoped to the
 *    manager's country. The DELETE route is excluded for both portals in
 *    web.php (Route::resource(...)->except(['destroy'])), so this was not
 *    reachable, but keeping a real override here is one less thing to get
 *    wrong if that route exclusion is ever lifted. Region already had the
 *    correct, scoped version; Country now shares it.
 *  - Region added ChangeUsersAgencyAction to every row unconditionally;
 *    Country (and Admin) gate it behind can('change-users-agency-switch-*').
 *    The action re-checks tenant scope itself either way (see
 *    ScopesAgencyActions), so this was a missing permission check, not a
 *    tenant-isolation gap. Both portals now gate it.
 *
 * Host classes supply the country-scope predicate, the handful of
 * portal-specific URLs, the two ajax search endpoints, and how a new
 * agency's country_id and creation bookkeeping field get set - the pieces
 * that legitimately differ because one portal manages a set of countries and
 * the other manages exactly one.
 *
 * Owner decision 2026-09-29 (#344): a region manager may only write its OWN
 * accounts (country-users, auth-users, roles, official messages) - agencies,
 * including reassigning an agency's BD via this same update()/form(), are
 * view-only for region now. agencyPortalIsReadOnly() (false by default) is a
 * minimal, additive hook rather than a restructure: s10-agency is unifying
 * this screen concurrently, and grid()/form() carry the real per-portal scope
 * predicate on purpose (see the class docblock above) - this hook is the one
 * line that differs, not a second copy of either method.
 */
trait AgencyPortalTrait
{
    use HasResourceActions;

    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("agencies");
    }

    protected function agencyPortalIsReadOnly(): bool
    {
        return false;
    }

    protected function denyAgencyPortalWriteWhenReadOnly(): void
    {
        if ($this->agencyPortalIsReadOnly()) {
            abort(403, trans('admin.deny'));
        }
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(__('Agencies'))
            ->description(__('List of Agencies'))
            ->row(function ($row) {
                $row->column(12, $this->grid());
            }));
    }

    protected function authorizeAgency($id): void
    {
        \App\Support\BatchIds::each($id, function ($one) {
            $inScope = $this->constrainAgenciesToPortal(Agency::where('id', $one))->exists();

            if (!$inScope) {
                abort(404, __('Agency not found'));
            }
        });
    }

    public function store()
    {
        $this->denyAgencyPortalWriteWhenReadOnly();

        return parent::store();
    }

    public function edit($id, Content $content)
    {
        $this->denyAgencyPortalWriteWhenReadOnly();
        $this->authorizeAgency($id);

        return parent::edit($id, $content
            ->title(__(@$this->title ?? ''))
            ->body($this->form()->edit($id)));
    }

    public function update($id)
    {
        $this->denyAgencyPortalWriteWhenReadOnly();
        $this->authorizeAgency($id);

        // Same concurrency guard as Admin\AgencyController::update(): lock the
        // agency row for the duration of the save so two concurrent ownership
        // transfers on the same agency can't interleave, and turn a lost race
        // on the UNIQUE index (agencies.app_owner_id) into a readable form
        // error instead of a raw QueryException.
        try {
            return DB::transaction(function () use ($id) {
                Agency::where('id', $id)->lockForUpdate()->first();

                return parent::update($id);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return $this->handleDuplicateOwner($e);
        }
    }

    protected function handleDuplicateOwner(\Illuminate\Database\QueryException $e)
    {
        // Only the app_owner_id UNIQUE index maps to this friendly message.
        // Other 1062s in the same transaction must NOT be masked as an
        // ownership conflict, so match the index name explicitly and rethrow
        // anything else.
        if (($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'uq_agencies_app_owner_id')) {
            $appOwnerId = request()->input('app_owner_id');
            $winner = $appOwnerId ? Agency::where('app_owner_id', $appOwnerId)->first() : null;

            $message = $winner
                ? __('This user is already an owner of agency: ') . $winner->name
                : __('This user is already an owner of another agency.');

            $error = new MessageBag([
                'app_owner_id' => [$message],
            ]);

            return back()->withInput()->withErrors($error);
        }

        throw $e;
    }

    public function destroy($id)
    {
        // #461: the vendor gets the canonical batch, never the raw string.
        $id = \App\Support\BatchIds::normalize($id);

        $this->denyAgencyPortalWriteWhenReadOnly();
        $this->authorizeAgency($id);

        return parent::destroy($id);
    }

    public function create(Content $content)
    {
        $this->denyAgencyPortalWriteWhenReadOnly();

        return parent::create($content
            ->title(__($this->title))
            ->body($this->form()));
    }

    public function show($id, Content $content)
    {
        return $this->profile($id, request(), $content);
    }

    /**
     * The profile's other filters are text the page reads back into its forms and links: a uid or page that is not one, or a day of the gift
     * tab that is not a date, is dropped from the request like a bad month (uid[]=, start_at=zzz were a 500 - Mariam's review of 1.8.27).
     */
    protected static function dropProfileFiltersThatAreNotOne(req $request): void
    {
        $bad = [];
        foreach (['uid', 'start_at', 'end_at', 'members_page', 'gift_page', 'target_page'] as $key) {
            $value = $request->input($key);
            $ok = match ($key) {
                'uid' => $value === null || is_string($value),
                'start_at', 'end_at' => $value === null || (is_string($value) && self::isFilterDay($value)),
                default => \Modules\AgencyApp\Support\TargetMonth::page($value) !== null,
            };
            if (! $ok) {
                $bad[] = $key;
            }
        }
        \Modules\AgencyApp\Support\TargetMonth::drop($request, ...$bad);
    }

    private static function isFilterDay(string $value): bool
    {
        try {
            Carbon::parse($value);

            return true;
        } catch (\Carbon\Exceptions\InvalidFormatException) {
            return false;
        }
    }

    public function profile($id, req $request, Content $content)
    {
        if (request('tab') === 'salary') { // legacy-alias: the tab was renamed; an old bookmark lands on the earnings tab (a blank page otherwise)
            return redirect()->to(request()->fullUrlWithQuery(['tab' => 'earnings']));
        }
        if (! Admin::user()->can('*')) {
            Permission::check('show-' . $this->permission_name);
        }

        // a year or month that is not one is dropped with a word to the admin; the page reads the checked numbers (they key its caches)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter($request);
        self::dropProfileFiltersThatAreNotOne($request);
        [$year, $month] = \Modules\AgencyApp\Support\TargetMonth::ofRequestOrNow();
        // a tab is a name: tab[]= is the first tab, not a 500 (Mariam's review of 1.8.28)
        $tab = is_string(request('tab')) && request('tab') !== '' ? request('tab') : 'members';
        // a portal sees none of the agency's money: its charges and earnings tabs are not loaded, whatever the request names
        if (in_array($tab, ['charges', 'earnings'], true)) {
            $tab = 'members';
        }

        $agency = $this->constrainAgenciesToPortal(Agency::query())
            ->with(['admins.user.profile', 'owner:id,name,uid', 'bd', 'owner.profile'])
            ->select(['id', 'name', 'app_owner_id', 'phone', 'bd_id', 'img', 'type'])
            ->find($id);

        if (!$agency) {
            $agency = $this->constrainAgenciesToPortal(ShippingAgency::query())
                ->with(['admins.user.profile', 'owner:id,name,uid', 'owner.profile'])
                ->select(['id', 'name', 'app_owner_id', 'phone', 'img', 'type'])
                ->find($id);
        }

        // an agency out of scope, of no country, or that is not there is "not found" like on every other screen (it was a bare
        // Exception, i.e. a 500)
        if (!$agency) {
            abort(404, __('Agency not found'));
        }
        if ($agency->type == 2) {
            return $this->portalShippingProfile($agency, $content);
        }

        $imageUrl = $this->agencyProfileImage($agency);

        // Null under the default monthly period, where the month IS the window
        // and the screen's own "August" heading is already true. Only a shorter
        // period makes a (month, year) report mean one window inside the month,
        // and then the heading has to say which one.
        $targetWindowLabel = AgencyTargetPeriod::windowLabel((int) $month, (int) $year);

        // the portals load the one tab that is open
        ['members' => $members, 'charges' => $charges, 'targetEarnings' => $targetEarnings, 'agencyJoinRequests' => $agencyJoinRequests,
            'memberTargets' => $memberTargets, 'agencyTarget' => $agencyTarget, 'rate' => $rate, 'stars' => $stars, 'heroes' => $heroes]
            = $this->loadAgencyProfileTabs($agency, $id, $month, $year, [$tab], withMoney: false);

        // the month's gift total of the agency (the header's diamonds) is not read here: it is the gifts' coin value, the platform admin's
        $giftLog = \Modules\AgencyApp\Services\Agencies\HostGiftReads::board('receiver', (int) $id, withProfile: true);

        $prefix = dashboardName();
        // the links of the page are the portal's own: its agencies list, its users' profiles (they named the BD panel's, which is gone, B4)
        $backUrl = url($prefix . '/agencies');
        $userUrlFor = fn ($u) => $u ? $this->portalUserProfileUrl($u->id) : '#';
        // what the member and target rows show beyond the user's own columns, for the whole page at once
        $memberRows = app(\Modules\AgencyApp\Services\Agencies\AgencyProfileMemberRows::class)->forMembers($members, withMoney: false);
        $targetRows = app(\Modules\AgencyApp\Services\Agencies\AgencyProfileMemberRows::class)->forTargets($memberTargets, $month, $year);
        return $content
            ->title(__('agency profile'))
            ->view('agencyapp::portal_agency_profile', compact(
                'backUrl',
                'userUrlFor',
                'memberRows',
                'targetRows',
                'agency',
                'prefix',
                'members',
                'charges',
                'targetEarnings',
                'agencyJoinRequests',
                'giftLog',
                'memberTargets',
                'targetWindowLabel',
                'agencyTarget',
                'rate',
                'stars',
                'heroes',
                'tab',
                'imageUrl'
            ));
    }

    /** the picture the profile page draws for an agency (its own, or the agency placeholder when the file is not there) */
    protected function agencyProfileImage($agency): string
    {
        $imageUrl = getImagePath($agency?->img);

        return isImageExists($imageUrl) ? $imageUrl : asset('images/icon-agency.jpg');
    }

    /**
     * The tabs of an agency profile, loaded for the tabs asked: every portal's profile page (the admin's loads all of them for its
     * client-side switching, the position portals load the one tab opened) goes through this one body.
     *
     * @param  list<string>  $tabs  members, charges, earnings, requests, targets
     * @return array<string, mixed>  the variables the page's views read; a tab that was not asked stays null
     */
    protected function loadAgencyProfileTabs($agency, $id, $month, $year, array $tabs, ?string $userUid = null, bool $withMoney = true): array
    {
        // a portal's page (withMoney false) reads no money: no charges, no earnings, no dollar target of the agency
        if (! $withMoney) {
            $tabs = array_values(array_diff($tabs, ['charges', 'earnings']));
        }
        $agencyId = $agency->id ?? $id;
        $out = ['members' => null, 'charges' => null, 'targetEarnings' => null, 'agencyJoinRequests' => null, 'memberTargets' => null, 'agencyTarget' => null, 'rate' => null, 'stars' => null, 'heroes' => null];

        if (in_array('members', $tabs, true)) {
            $out['members'] = $agency->members()
                ->when($userUid !== null, fn ($query) => $query->where('uid', $userUid))
                ->select('id', 'name', 'uid', 'total_days', 'agency_id', 'country_id')
                ->with('country', 'agencyUserJob', 'profile')
                ->paginate(10, ['*'], 'members_page');
        }

        if (in_array('charges', $tabs, true)) {
            $out['charges'] = $agency->senderCharges()
                ->with(\Modules\Wallet\Services\Charges\ChargePartyPresenter::chargerRelationsQuery())
                ->latest()
                ->paginate(10, ['*'], 'charges_page');
            \Modules\Wallet\Services\Charges\ColorNamePacks::prefetchForCharges($out['charges']);
        }

        if (in_array('earnings', $tabs, true)) {
            $out['targetEarnings'] = AgencyTargetEarning::query()
                ->where('agency_id', $id)
                ->select(['id', 'earning_usd', 'cut_amount', 'month', 'year', 'created_at'])
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'earnings_page');
        }

        if (in_array('requests', $tabs, true)) {
            $out['agencyJoinRequests'] = AgencyJoinRequest::query()
                ->where(['agency_id' => $id, 'status' => 0])
                ->with(['user.profile', 'user.country'])
                ->whereHas('user')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'join_page');
        }

        if (in_array('targets', $tabs, true)) {
            $window = fn ($query) => AgencyTargetPeriod::scopeWindow(
                $query->where('agency_id', $agencyId)->where('add_month', $month)->where('add_year', $year),
                $month,
                $year
            );

            $out['memberTargets'] = $agency->members()
                ->whereHas('targets', fn ($query) => $window($query))
                ->with(['profile', 'targets' => fn ($query) => $window($query)->orderByDesc('period_start')->orderByDesc('id')])
                ->paginate(10, ['*'], 'target_page');

            if ($withMoney) {
                [$out['agencyTarget'], $out['rate']] = Cache::remember("agency_{$id}_rate_{$month}_{$year}", 600, fn () => $this->rateAgency($agencyId, $month, $year));
            }
            $out['stars'] = Cache::remember("agency_{$id}_stars_{$month}_{$year}", 600, fn () => $this->monthBoard('receiver', $month, $year, $agencyId));
            $out['heroes'] = Cache::remember("agency_{$id}_heroes_{$month}_{$year}", 600, fn () => $this->monthBoard('sender', $month, $year, $agencyId));
        }

        return $out;
    }

    /**
     * A charge agency reached through a portal's agency profile: its name, phone and owner. Its sent and received charges are amounts
     * row by row, and a portal sees none of the app's money (Karam's crawl 11-12, A9) - no list is read, whatever the request names.
     */
    private function portalShippingProfile(ShippingAgency $agency, Content $content)
    {
        return $content->title(__('agency profile'))
            ->view('agencyapp::portal_shipping_agency_profile', [
                'agency' => $agency, 'tab' => null,
                'backUrl' => url(dashboardName() . '/agencies'),
                'ownerUrl' => $agency->owner ? $this->portalUserProfileUrl($agency->owner->id) : null,
            ] + array_fill_keys(['resiveds', 'charges', 'totalReceive', 'totalSend'], null));
    }

    /** the agency's board of one side for a month ($side is 'receiver' or 'sender': the gifts feature picks the column, never the caller) */
    public function monthBoard(string $side, $month, $year, $agencyId)
    {
        return \Modules\AgencyApp\Services\Agencies\HostGiftReads::board(
            $side,
            (int) $agencyId,
            Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)),
            Boundaries::window(Boundaries::MONTH, Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)))[1],
            positiveOnly: true,
            withProfile: true,
        );
    }

    public function rateAgency($agencyId, $month, $year)
    {
        $agencyTarget = UserTargetEarning::where('user_agency_id', $agencyId)
            ->whereBetween('created_at', [
                Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)),
                Boundaries::window(Boundaries::MONTH, Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)))[1],
            ])
            ->sum('agency_earning_usd');
        $minValue = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->lastUnderUsd($agencyTarget);
        $rate = (@$minValue->agency_share / 100) * @$agencyTarget;
        return [$agencyTarget, $rate];
    }

    protected function grid()
    {
        $grid = new Grid(new Agency);

        $cacheKey = "agencies_grid_" . md5(json_encode(request()->all()));
        $grid->model()
            ->select(['agencies.id', 'agencies.name', 'agencies.app_owner_id', 'agencies.phone_code', 'agencies.phone', 'agencies.img', 'agencies.is_frozen', 'agencies.created_by'])
            ->with(['owner:id,name,uid', ...\App\Support\UserPayload::value(null, 'bag_eager', 'owner', [], ['shape' => 'packs']), 'owner.profile', 'agencySalaries', 'creator'])
            ->where(function ($query) {
                $query
                    ->whereDoesntHave('additionalInfo')
                    ->orWhereHas('additionalInfo', fn($query) => $query->where('status', 1));
            })
            ->with(['owner' => function ($query) {
                $query->select('users.id', 'users.name', 'users.uid');
            }])
            ->orderByDesc('agencies.id');

        $this->constrainAgenciesToPortal($grid->model(), 'agencies.country_id');

        if (request("active") == true) {
            $grid->model()->whereHas("agencySalaries", function ($q) {
                $q->where('month', now()->month)
                    ->where('year', now()->year);
            });
        }

        if (request()->created == 'today') {
            $grid->model()->whereBetween('agencies.created_at', Boundaries::window(Boundaries::DAY));
        }

        if (request()->created == 'month') {
            $grid->model()->whereBetween('agencies.created_at', [
                Boundaries::range(Boundaries::MONTH)[0],
                Boundaries::window(Boundaries::MONTH)[1],
            ]);
        }

        if (request()->pending == 1) {
            $grid->model()->whereHas('joinRequests', fn($q) => $q->where('status', 1));
        }

        // Grid column display() closures are rebound to the row model
        // (Closure::bind), so $this inside them is an Agency, not this
        // controller. Captured 'use' variables are unaffected by that
        // rebinding, which is why the portal hooks are reached through $self.
        $self = $this;

        $grid->column('name', __('Agency'))
            ->display(function ($name) use ($self) {
                $cacheKey = "agency_image_{$this->id}";
                $image = Cache::remember($cacheKey, 3600, function () {
                    $path = @$this->img;
                    $defaultImage = asset("images/icon-agency.jpg");
                    $url = getImagePath($path) ?? $defaultImage;

                    if (!isImageExists($url)) {
                        $url = $defaultImage;
                    }

                    return handleShowImageWithTypes($this->id, $url, 40, 40);
                });

                $profileUrl = $self->portalAgencyProfileUrl($this->id);

                $name = e($name);
                return "
                    <a href='{$profileUrl}' style='text-decoration: none; color: inherit;'>
                        <div style='display: flex; align-items: center; gap: 10px;'>
                            {$image}
                            <div style='display: flex; flex-direction: column;'>
                                <span style='text-decoration: underline; cursor: pointer;'>{$name}</span>
                                <span style='font-size: smaller;'>ID: {$this->id}</span>
                            </div>
                        </div>
                    </a>
                ";
            })->sortable();

        $grid->column('owner.name', trans('owner'))->display(function ($name) use ($self) {
            if (!$this->owner) {
                return "<span class='text-muted'>" . __('No owner') . "</span>";
            }

            $uid = e(@$this->owner->uid);
            $path = \App\Support\Avatar::of($this->owner);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $showUrl = $this->owner ? $self->portalUserProfileUrl($this->owner->id) : 0;
            $name = e($name);
            return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    $image
                    <div>
                       <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                         <span style='text-decoration: underline; cursor: pointer;'>$name</span>
                        </a>
                        <span style='font-size: smaller;'>UID: $uid</span>
                    </div>
                </div>
            ";
        })->sortable(['users.name' => 'asc']);

        $grid->column('phone', trans('phone'))->display(function ($number) {
            if (!$number) return '-';

            $iconUrl = asset('images/phone.jpg');
            $phoneCode = e($this->phone_code);
            $locale = app()->getLocale();

            $direction = (isRtl($locale)) ? 'row-reverse' : 'row';
            $margin = (isRtl($locale)) ? 'margin-left:5px;' : 'margin-right:5px;';

            $number = e($number);
            return "
                <div style='display: ; align-items: center; flex-direction: {$direction};'>
                    <img src='{$iconUrl}' alt='flag' width='20' height='20' style='{$margin} filter: invert(1);'>
                    <span style='direction:ltr; unicode-bidi:bidi-override;'>{$phoneCode}{$number}</span>
                </div>
            ";
        })->sortable();

        // no wallet column: an agency's dollars and coins are the platform admin's, not a portal's (owner 2026-11-05, #334)
        $grid->column('created_by', __('Creator'))->display(function ($creatorId) {
            return app(\Modules\AgencyApp\Admin\Presenters\CreatorPresenter::class)->show($creatorId);
        });
        $permission = $this->permission_name;
        // read before the closure: Encore binds a row-actions closure to the displayer, so $this inside it is not this screen
        $readOnly = $this->agencyPortalIsReadOnly();
        $grid->actions(function ($actions) use ($permission, $readOnly) {
            $model = $actions->row;
            $actions->disableView();
            // An agency is a permanent entity: it is never deleted, only left
            // ownerless (owner 2026-09-01). The destroy route itself is
            // excluded in web.php; disableDelete() only hides the grid's own
            // generic delete link.
            $actions->disableDelete();
            // #344: region never writes an agency at all now, including
            // reassigning a host to another agency - this row action posts to
            // _handle_action_ regardless of what the grid draws, which is why
            // Region\Http\Controllers\HandleController also drops
            // ChangeUsersAgencyAction from its allow-list.
            if (!$readOnly
                && (Admin::user()->can('change-users-agency-switch-' . $permission) || Admin::user()->can('*'))) {
                $actions->add(new ChangeUsersAgencyAction($model->id));
            }
        });

        if ($this->agencyPortalIsReadOnly()) {
            $grid->disableCreateButton();
            $grid->actions(function ($actions) {
                $actions->disableEdit();
            });
        }

        $grid->disableExport();
        $grid->disableRowSelector();

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();

            $filter->disableIdFilter();
            $filter->equal('id', __('agency id'));

            $filter->where(function ($query) {
                $query->whereHas('owner', function ($subQuery) {
                    $subQuery->where('uid', 'like', "%{$this->input}%");
                });
            }, __('UID'))->placeholder(__('search for host by UID'));
        });

        $this->extendGrid($grid);

        return $grid;
    }

    protected function form()
    {
        $form = new Form(new Agency());

        $form->display('ID');

        $this->addMainFields($form);
        $this->addPhoneFields($form);
        $this->addSavingLogic($form);
        $this->addSavedLogic($form);
        $this->addFooter($form);

        return $form;
    }

    protected function addMainFields(Form $form)
    {

        if ($form->isEditing()) {
            $form->tools(function (Form\Tools $tools) {
                $tools->disableDelete();
            });
        }

        if (!$form->isEditing()) {
            $form->row(function ($row) use ($form) {
                $row->width(12)->select('bd_id', __('bd id'))->options($this->bdOptions())->ajax($this->bdSearchAjaxUrl(), 'id', 'name')->rules($this->bdFieldRules($form), ['required' => __('agencyapp::dashboard.an_agency_needs_a_bd')]);
                $row->width(12)->select('app_owner_id', __('app owner id'))->options($this->ownerOptions())->ajax($this->ownerSearchAjaxUrl(), 'id', 'name')->rules(array_merge(['required'], $this->ownerFieldRules($form)));
                $row->width(12)->text('name', __('agency name'))->rules('required');
                $row->width(12)->hidden('status', __('status'))->default(1);
                $this->additionalCreateHiddenField($row);
            });
        } else {
            $form->row(function ($row) use ($form) {
                $row->width(12)->select('bd_id', __('bd id'))->options($this->bdOptions())->ajax($this->bdSearchAjaxUrl(), 'id', 'name')->rules($this->bdFieldRules($form), ['required' => __('agencyapp::dashboard.an_agency_needs_a_bd')]);
                // Not required on edit: an existing agency can legitimately
                // have no owner (owner withdrew; the seat stays vacant until
                // an admin assigns someone — owner 2026-09-01). Leaving this
                // empty saves the agency with app_owner_id = NULL; picking a
                // user here assigns them as the new owner through the same
                // transfer logic below.
                // ->config() must be set BEFORE ->ajax(): ajax() bakes the
                // current $this->config into the select2 init script
                // immediately (as a JSON string), so setting config after it
                // would be silently ignored.
                $row->width(12)->select('app_owner_id', __('app owner id'))
                    ->options($this->ownerOptions())
                    ->config('placeholder', __('No owner - select a user to assign'))
                    ->ajax($this->ownerSearchAjaxUrl(), 'id', 'name')
                    ->rules($this->ownerFieldRules($form))
                    ->help(__('Leave empty to keep this agency without an owner.'));
                $row->width(12)->text('name', __('agency name'))->rules('required');
                $row->width(12)->hidden('status', __('status'))->default(1);
                $this->additionalCreateHiddenField($row);
            });
        }
    }

    /**
     * bd_id is a select2 ajax field. Each portal points it at a SCOPED search
     * endpoint (region: users-bd-by-countries, filtered to the region
     * account's countries), but nothing ever re-checked the id that comes
     * back in the POST - the field carried no rules at all, not even exists.
     * So a posted id that resolves to nothing reached app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->find() as null, and
     * a posted id belonging to a BD the actor cannot see attached the agency
     * to it (and, in the region portal, stamped that BD's country on it).
     *
     * The stored value is always accepted: a BD of another country is valid
     * on an agency (owner 11-24, a BD works across countries), and
     * re-validating it on the next edit would lock the agency's own manager
     * out of its form. With the BD add-on the box is required: no agency
     * without a BD (owner 11-24).
     */
    protected function bdFieldRules(Form $form): array
    {
        // 'integer' before the closure, and 'bail' so the closure never sees a
        // value that failed it: (int) '<stored>.6' equals the stored id here,
        // while MySQL rounds the raw string into the next id (#128 review).
        $presence = \Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled() ? 'required' : 'nullable';

        return ['bail', $presence, 'integer', 'min:1', function ($attribute, $value, $fail) use ($form) {
            if (blank($value) || (int) $value === (int) $form->model()->bd_id) {
                return;
            }

            if (!$this->bdIsInPortalScope((int) $value)) {
                // the same neutral answer for a BD that does not exist and one this account may not pick (see the charger-agency form)
                $fail(__('The selected BD no longer exists. Pick another BD.'));
            }
        }];
    }

    /**
     * Which BD rows this portal's actor may attach an agency to. Mirrors the
     * endpoint behind bdSearchAjaxUrl(); the admin and country portals search
     * every BD (users-bd2), so existence is their whole scope.
     */
    protected function bdIsInPortalScope(int $bdId): bool
    {
        return app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->exists($bdId);
    }

    /**
     * app_owner_id is the same shape of hole bdFieldRules() closed: a scoped
     * select2 endpoint and an unchecked POST. In the region portal the owner
     * also decides the agency's country when its BD is the default one, so an
     * owner from outside the region moved the agency out of it
     * (voice-room/meow-live-backend#128). The stored owner is accepted for the
     * same reason the stored BD is.
     */
    protected function ownerFieldRules(Form $form): array
    {
        return ['bail', 'nullable', 'integer', 'min:1', function ($attribute, $value, $fail) use ($form) {
            if (blank($value) || (int) $value === (int) $form->model()->app_owner_id) {
                return;
            }

            if (!$this->ownerIsInPortalScope((int) $value)) {
                // the same neutral answer for a user that does not exist and one this account may not pick (see the charger-agency form)
                $fail(__('agencyapp::dashboard.userNotFound'));
            }
        }];
    }

    /** Which app users this portal's actor may make an agency owner. */
    protected function ownerIsInPortalScope(int $userId): bool
    {
        return User::whereKey($userId)->exists();
    }

    protected function bdOptions($editing = false)
    {
        return function ($value) use ($editing) {
            return app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->labels($value);
        };
    }

    protected function ownerOptions()
    {
        return function ($value) {
            $ops = [];
            foreach (User::where('id', $value)->get() as $user) {
                $ops[$user->id] = $user->uid . '_' . $user->name;
            }
            return $ops;
        };
    }

    protected function addPhoneFields(Form $form)
    {
        $form->row(function ($row) {
            $row->width(9)->text('phone', __('agency whatsApp number'))
                ->attribute('id', 'phone-input')
                ->attribute('maxlength', 13)
                ->default(function ($form) {
                    if ($form->model()->phone && $form->model()->phone_code) {
                        return $form->model()->phone;
                    }
                    return null;
                });

            $row->hidden('phone_code')->default(function ($form) {
                return $form->model()->phone_code ?? '';
            });

            $row->html(view('agencyapp::partials.phone-intl')->render());
        });

        if (Session::has('show_alert')) {
            $form->html('<script>alert(' . json_encode(__('Please choose the agency type first')) . ');</script>');
        }

    }

    protected function addSavingLogic(Form $form)
    {
        $form->saving(function (Form $form) {
            // Validated as integers above; write them as integers too, so what
            // is stored is exactly the id the scope rules approved.
            if (filled($form->bd_id)) {
                $form->bd_id = (int) $form->bd_id;
            }

            // Absent is not cleared: a PUT without app_owner_id keeps the owner.
            // Posted empty (or 0) persists as NULL, never '' (1366s under strict
            // SQL mode) or 0 (collides with every other ownerless agency under
            // uq_agencies_app_owner_id_type). Ownerless is valid (owner 2026-09-01).
            if (request()->has('app_owner_id')) {
                $appOwnerId = (int) $form->input('app_owner_id') ?: null;
                $form->app_owner_id = $appOwnerId;
            } else {
                $appOwnerId = $form->model()->app_owner_id;
            }

            // no agency without a BD and no default BD (owner 11-24): an empty box, or a posted-but-empty one on edit (the field being
            // cleared), is refused on the field, the admin twin's rule
            if (\Modules\AgencyApp\Support\AgencyNeedsABd::missing($form)) {
                return back()->withInput()->withErrors(new \Illuminate\Support\MessageBag(['bd_id' => [__('agencyapp::dashboard.an_agency_needs_a_bd')]]));
            }
            $this->assignAgencyCountryOnSave($form);

            $originalOwnerId = $form->model()->getOriginal('app_owner_id');
            $currentAgencyId = $form->model()->id ?? null;

            if ($appOwnerId) {
                $existingAgency = Agency::where('app_owner_id', $appOwnerId)
                    ->when($currentAgencyId, function ($query) use ($currentAgencyId) {
                        $query->where('id', '!=', $currentAgencyId);
                    })
                    ->first();

                if ($existingAgency) {
                    $error = new MessageBag([
                        'app_owner_id' => [__('This user is already an owner of agency: ') . $existingAgency->name],
                    ]);

                    return back()->withInput()->withErrors($error);
                }
            }

            // Carried over from the Bd portal, the only one that had it: the
            // owner check above only catches a user who already OWNS another
            // agency. A user can be a plain MEMBER of one (agency_id set,
            // app_owner_id not) without tripping it, and assigning them owner
            // here would give them two agencies at once - membership never
            // transfers on an ownership save, so the old membership is left
            // dangling. Only relevant when the save is actually about to
            // change who owns this agency.
            if ($appOwnerId && $appOwnerId != $originalOwnerId) {
                $newOwnerUser = User::find($appOwnerId);

                if ($newOwnerUser && $newOwnerUser->agency_id && $newOwnerUser->agency_id != $currentAgencyId) {
                    $error = new MessageBag([
                        'app_owner_id' => [__('This user is already a member of another agency')],
                    ]);

                    return back()->withInput()->withErrors($error);
                }
            }

            // Normalised above: a cleared field is NULL here, never '' (which
            // passed `!== null` and reached userJoinAgency() as user_id '').
            $newOwnerId = $appOwnerId;
            $form->model()->type = 1;

            if ($form->model()->exists && $newOwnerId !== null && $newOwnerId != $originalOwnerId) {
                $agencyId = $form->model()->id;
                \Modules\AgencyApp\Services\Agencies\AgencyMembershipService::userJoinAgency($originalOwnerId, $newOwnerId, $agencyId);

                // Owner directive 2026-09-01: losing app_owner_id is an ownership
                // change, not a membership change. The former owner is
                // deliberately left untouched here (agency_id / is_host stay as
                // they are) — they remain a host of this agency until they leave
                // on their own or an admin kicks them from the Hosts page, where
                // they must still be listed. Do not add a detach here.
            }

            $newOwner = User::find(intval($appOwnerId));
            if ($newOwner) {
                // Use centralized method to assign new owner.
                app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($newOwner, $form->model()->id, 2);
                $newOwner->is_host = 1;
                $newOwner->save();
            }
        });
    }

    protected function addFooter(Form $form)
    {
        $form->footer(function ($footer) {
            $footer->disableEditingCheck();
            $footer->disableCreatingCheck();
        });
    }
    public function response()
    {
        if (is_null($this->response)) {
            $this->response = new Response();
        }

        if (method_exists($this, 'dialog')) {
            $this->response->swal();
        } else {
            $this->response->toastr();
        }

        return $this->response;
    }

    /**
     * Confine an Agency/ShippingAgency query (or the grid's model) to what
     * this portal may see. $countryColumn lets callers disambiguate the
     * column on a query that already touches other tables (the grid selects
     * agencies.* explicitly).
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    abstract protected function constrainAgenciesToPortal($query, string $countryColumn = 'country_id');

    /** Where the agency-name cell links to. */
    abstract protected function portalAgencyProfileUrl($id): string;

    /** Where the owner card links to. */
    abstract protected function portalUserProfileUrl($id): string;

    /** select2 ajax endpoint for the bd_id field. */
    abstract protected function bdSearchAjaxUrl(): string;

    /** select2 ajax endpoint for the app_owner_id field. */
    abstract protected function ownerSearchAjaxUrl(): string;

    /** How this portal decides the country_id of the agency being saved. */
    abstract protected function assignAgencyCountryOnSave(Form $form): void;

    /** The one extra bookkeeping field this portal stamps on creation. */
    abstract protected function additionalCreateHiddenField($row): void;
}
