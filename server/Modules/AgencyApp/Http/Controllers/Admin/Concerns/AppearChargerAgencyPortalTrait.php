<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Concerns;

use App\Helpers\Common;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;
use Modules\AgencyApp\Entities\AgencyFreezeHistory;

/**
 * The charger-agency ("shipping agency") grid / profile / form pipeline: the ONE copy the platform's screen
 * (AppearChargerAgencyController) and the country and region portals (PortalShippingAgenciesController) all run.
 *
 * It used to be two copies (the platform's own, 557 lines, and this one) that drifted. What the merge found, each pinned by
 * tests/Feature/Admin/AppearChargerAgencyOneCopyTest:
 *
 *  - the portals' profile page loaded only the open tab, but the page switches tabs in the browser without a request: a click on the
 *    other tab showed an empty list until the page was reloaded. The platform's loaded the three. The three screens load the three now;
 *  - the portals' coin-log tab asked for user_type 'shipping_agency' only, the platform's also for the class name older writers stored
 *    (CoinLogRepository asks for both): the three ask for both, and the page name of that list is coins_page everywhere (the portals
 *    paged it with the received tab's name);
 *  - a freeze from a portal wrote no agency_freeze_histories row (#44 put the audit on the platform's screen only): the three write it;
 *  - the platform's owner picker had no validation but "required": an owner who already owns a charger agency was a database error
 *    (500), a user id that does not exist was stored. The three screens give the same message;
 *  - the platform's show page read a USER with the agency's id (detail() asked for User::findOrFail), the portals the agency;
 *  - the platform's switch columns were sortable on columns the table does not have (an `ORDER BY` error), only is_frozen is now;
 *  - the portals' copy of transferSalary (the earnings-transfer switch) had no permission check and no route; deleted. The switch is
 *    the platform screen's own (its route, its permission).
 *
 * Region and Country had been 93.3% identical before the first extraction, and three of the differences were live gaps, not intended
 * variation: profile() never called authorizeShippingAgency() on the region portal (any region admin could read another tenancy's
 * shipping agency), shippingProfile() had the identical gap, and Country's (and Admin's) grid() never called $this->extendGrid($grid).
 * All three are closed here.
 *
 * A fourth difference went the other way and is gone from all three screens rather than shared: on an owner change, Country and Admin
 * tried to delete the previous owner's mirror admin_users row (found by the owner's uid). It never ran, it could not have run, and it
 * must not run - the three measurements are in Modules/AgencyApp/Tests/Feature/Security/OwnerTransferCleanupTest.php. Losing app_owner_id ends
 * OWNERSHIP, not access - the same rule AgencyObserver::updated() already follows, which deletes the mirror row only from deleted().
 *
 * What a screen decides is a hook below: the scope predicate, the profile and owner links, the owner-search endpoint, how a new
 * agency's country is set, the columns that are the platform's own, and whether the switches need their own permission.
 *
 * Owner decision 2026-09-29 (#344): a region manager only writes its OWN accounts - shipping agencies, including the three inline
 * switches, are view-only for region (shippingAgencyPortalIsReadOnly(), false by default).
 */
trait AppearChargerAgencyPortalTrait
{
    protected function shippingAgencyPortalIsReadOnly(): bool
    {
        return false;
    }

    /** the charge agency's coin wallet, its sent / received totals and the export: the platform screen only (a portal answers false) */
    protected function shippingAgencyShowsMoney(): bool
    {
        return true;
    }

    /**
     * Creating a charge agency and granting its mark (the charge_agency switch) are the platform admin's alone (owner 2026-11-05):
     * a country or region portal never does either, whatever permission its account holds. The platform screen leaves it false.
     */
    protected function shippingAgencyCreateAndGrantAreAdminOnly(): bool
    {
        return false;
    }

    protected function denyShippingAgencyCreateWhenAdminOnly(): void
    {
        if ($this->shippingAgencyCreateAndGrantAreAdminOnly()) {
            abort(403, __('you dont have permission'));
        }
    }

    protected function denyShippingAgencyPortalWriteWhenReadOnly(): void
    {
        if ($this->shippingAgencyPortalIsReadOnly()) {
            abort(403, trans('admin.deny'));
        }
    }

    public function index(Content $content)
    {
        $content = $this->shippingAgencyIndexRows($content->title(trans('appear-charger-agency')));

        $content = $content->row(function ($row) {
            $row->column(12, $this->grid());
        });
        return parent::index($content);
    }

    /** Rows above the grid (the platform's screen puts its earnings-transfer box here). */
    protected function shippingAgencyIndexRows(Content $content): Content
    {
        return $content;
    }

    /**
     * Whether the two charger switches and the freeze switch are the separately-grantable `switches-switch-<screen>` permission's to
     * show and to accept (the portals), or come with the edit permission the route already demands (the platform's screen).
     */
    protected function chargerSwitchesNeedTheirOwnPermission(): bool
    {
        return true;
    }

    protected function canUseChargerSwitches(): bool
    {
        return !$this->chargerSwitchesNeedTheirOwnPermission()
            || Admin::user()->can('switches-switch-' . $this->permission_name)
            || Admin::user()->can('*');
    }

    /**
     * A portal manager may only act on shipping agencies inside their own
     * tenancy - the same scope the grid already applies.
     *
     * Without it, show/edit/update resolved any shipping agency by raw id, and
     * update() (which bypassed the permission check entirely) could reassign
     * ownership of another tenancy's agency. 404 rather than 403 so the
     * existence of another tenancy's record is not disclosed.
     */
    protected function authorizeShippingAgency($id): void
    {
        $inScope = $this->constrainShippingAgenciesToPortal(ShippingAgency::where('id', $id))->exists();

        if (!$inScope) {
            abort(404, __('Agency not found'));
        }
    }

    /**
     * The grid's frozen switch posts { is_frozen, _edit_inline } and nothing
     * else. That request is the only way a shipping agency is frozen or
     * unfrozen: the edit form used to carry hidden is_frozen/type fields, so
     * any PUT unfroze the agency or turned it into a host agency (#139).
     */
    protected function isFreezeSwitchRequest(): bool
    {
        $columns = array_keys(request()->except(['_token', '_method', '_edit_inline', '_pjax']));

        // Only an update: on store() this shape skipped saving() and created
        // an empty shipping agency.
        return request()->isMethod('PUT')
            && request()->has('_edit_inline')
            && $columns === ['is_frozen']
            && in_array((string) request('is_frozen'), ['0', '1'], true);
    }

    /**
     * The write-side twin of the `switches-switch-` gate the grid applies to
     * decide whether to RENDER the two charger switches.
     *
     * Hiding a column is not a gate: the switch is an ordinary
     * PUT charge-agencies/{id} with one field, so a portal manager the owner
     * had explicitly denied the switch permission only had to send that PUT by
     * hand. The default portal grant is browse/create/edit
     * (PermissionTypeSeeder:1456 - `switches-switch` is an `additional`, not
     * part of the COUNTRY/REGION set), so before this the denied manager was
     * exactly the common case.
     *
     * It fires only when a switch key is actually present, so the ordinary
     * rename/rephone save of a manager without the permission is untouched -
     * and it fires from saving(), so a refused request writes nothing at all
     * rather than saving the row and then failing.
     */
    protected function authorizeChargerSwitches(Form $form): void
    {
        if ($form->input('charge_agency') !== null && $this->shippingAgencyCreateAndGrantAreAdminOnly()) {
            abort(403, __('you dont have permission'));
        }

        $sendsASwitch = $form->input('charge_agency') !== null
            || $form->input('appear_charger_agency') !== null;

        if (!$sendsASwitch) {
            return;
        }

        if ($this->canUseChargerSwitches()) {
            return;
        }

        abort(403, __('you dont have permission'));
    }

    /**
     * voice-room/meow-live-backend#44: one row per ACTUAL is_frozen change - getOriginal() is the value as loaded
     * (isFreezeSwitchRequest() already confirmed this request only ever carries is_frozen, and saving() fires before the submission is
     * written onto the model), so a no-op save writes nothing.
     */
    protected function recordFreezeHistoryIfChanged(Form $form): void
    {
        $agency = $form->model();
        $before = (bool) $agency->getOriginal('is_frozen');
        $after = (bool) request('is_frozen');

        if ($before === $after) {
            return;
        }

        AgencyFreezeHistory::create([
            'agency_id' => $agency->id,
            'admin_id' => Admin::user()?->id,
            'frozen' => $after,
            'created_at' => now(),
        ]);
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        $this->authorizeShippingAgency($id);

        return parent::show($id, $content
            ->title(trans('appear-charger-agency'))
            ->body($this->detail($id)));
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
        $this->denyShippingAgencyPortalWriteWhenReadOnly();
        $this->authorizeShippingAgency($id);

        return parent::edit($id, $content
            ->title(trans('appear-charger-agency'))
            ->body($this->form()->edit($id)));
    }

    public function store()
    {
        $this->denyShippingAgencyPortalWriteWhenReadOnly();
        $this->denyShippingAgencyCreateWhenAdminOnly();

        // No inline create exists; the switch shape here used to create an empty
        // shipping agency (#139 review).
        if (request()->has('_edit_inline') || request()->has('_editable')) {
            return response()->json([
                'status'  => false,
                'message' => __('validation.prohibited', ['attribute' => 'inline edit']),
            ], 422);
        }

        return parent::store();
    }

    public function create(Content $content)
    {
        $this->denyShippingAgencyPortalWriteWhenReadOnly();
        $this->denyShippingAgencyCreateWhenAdminOnly();

        return parent::create($content
            ->title(trans('appear-charger-agency'))
            ->body($this->form()));
    }

    public function update($id)
    {
        $this->denyShippingAgencyPortalWriteWhenReadOnly();
        $this->authorizeShippingAgency($id);

        return parent::update($id);
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {

        $grid = new Grid(new ShippingAgency());

        $grid->model()->with($this->shippingAgencyGridRelations());
        // who holds the right to charge, read once for the whole page (the charge agency add-on keeps the grants)
        $granted = array_flip(app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->grantedIds());
        $this->constrainShippingAgencyGrid($grid->model());
        $grid->model()->orderByDesc('id');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->like('owner.uid', __('UID'))->placeholder(__('Search by UID'));
        });

        $grid->column('id', __('Id'))->sortable();

        $this->addShippingAgencyIdentityColumns($grid);

        // `switches-switch-shipping-agency` is a real, separately-grantable
        // permission (PermissionTypeSeeder: shipping-agency carries the
        // `switches-switch` extra). The portals honour it: without the gate,
        // a manager the owner had explicitly denied the switch permission
        // could still freeze a shipping agency or flip its charging rights.
        // #344: region never sees the switch either - a plain label, same
        // shape as BdController's earnings_transfer_enabled column post-#338.
        if ($this->canUseChargerSwitches()) {
            $col = $grid->column('charge_agency', __("Charge-agency"))
                ->display(function () use ($granted) {
                    return isset($granted[(int) $this->id]) ? 1 : 0;
                });
            if (!$this->shippingAgencyPortalIsReadOnly() && !$this->shippingAgencyCreateAndGrantAreAdminOnly()) {
                $col->switch(Common::getSwitchStates());
            }

            $col = $grid->column('appear_charger_agency', __("Appear charger agency"))
                ->display(function () {
                    return $this->owner && $this->owner->appear_charger_agency ? 1 : 0;
                });
            if (!$this->shippingAgencyPortalIsReadOnly()) {
                $col->switch(Common::getSwitchStates());
            }

            // the only one of the three the table has: a sort on the other two is an unknown column
            $col = $grid->column('is_frozen', __("frozen"))
                ->display(function () {
                    return $this->is_frozen ? 1 : 0;
                })->sortable();
            if (!$this->shippingAgencyPortalIsReadOnly()) {
                $col->switch(Common::getSwitchStates());
            }

            $this->addShippingAgencyColumnsAfterSwitches($grid);
        }
        $grid->column('created_by', __('Creator'))->display(function ($creatorId) {
            return app(\Modules\AgencyApp\Admin\Presenters\CreatorPresenter::class)->show($this->creator ?: $creatorId);
        });
        $this->addShippingAgencyColumnsAfterCreator($grid);
        // read before the closure: Encore binds a row-actions closure to the displayer, so $this inside it is not this screen
        $readOnly = $this->shippingAgencyPortalIsReadOnly();
        $grid->actions(function ($actions) use ($readOnly) {
            $actions->disableView();
            // A shipping agency is on the same `agencies` table as host
            // agencies and shares uq_agencies_app_owner_id_type: soft-deleting
            // it left its owner permanently locked out of owning another
            // shipping agency (owner 2026-09-01: no agency of any type is
            // ever deleted, only left ownerless). The destroy route itself is
            // excluded in the route table; disableDelete() only hides the grid's
            // own generic delete link.
            $actions->disableDelete();
            if ($readOnly) {
                $actions->disableEdit();
            }
        });
        if ($this->shippingAgencyPortalIsReadOnly() || $this->shippingAgencyCreateAndGrantAreAdminOnly()) {
            $grid->disableCreateButton();
        }
        $grid->disableExport();
        $exportLabel = $this->shippingAgencyExportLabel();
        // the export of the charge agencies is the platform admin's: a portal draws no button (its route already refuses a portal account)
        $showsMoney = $this->shippingAgencyShowsMoney();
        $grid->tools(function (Grid\Tools $tools) use ($exportLabel, $showsMoney) {
            if (! $showsMoney) {
                return;
            }
            $query = request()->query(); // يحصل على كل الفلاتر المفعّلة في الصفحة

            $exportUrl = route('charge-agency-export-report') . '?' . http_build_query($query);

            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button($exportUrl, $exportLabel, 'fa fa-download', 'secondary', 'sm', '_blank'));
        });
        $this->extendGrid($grid);
        return $grid;
    }

    /** What the grid loads for its rows. */
    protected function shippingAgencyGridRelations(): array
    {
        return ['owner.profile', 'creator'];
    }

    /** The grid's own list scope (the portals': what the account may see; the platform's: its optional country filter). */
    protected function constrainShippingAgencyGrid($query)
    {
        return $this->constrainShippingAgenciesToPortal($query);
    }

    protected function shippingAgencyExportLabel(): string
    {
        return __('agencyapp::country_portal.exportExcel');
    }

    /** The agency cell and the owner cell (the portals' look; the platform's screen draws its own). */
    protected function addShippingAgencyIdentityColumns(Grid $grid): void
    {
        // Grid column display() closures are rebound to the row model
        // (Closure::bind), so $this inside them is a ShippingAgency, not this
        // controller. Captured 'use' variables are unaffected by that
        // rebinding, which is why the portal hooks are reached through $self.
        $self = $this;

        $grid->column('name', __('Agency'))
            ->display(function ($name) use ($self) {
                $imageUrl = Cache::remember("agency_image_url_{$this->id}", 3600, function () {
                    $defaultImage = asset("images/icon-agency.jpg");
                    $url = getImagePath(@$this->img) ?? $defaultImage;

                    return isImageExists($url) ? $url : $defaultImage;
                });

                return \Modules\AgencyApp\Admin\Support\GridCells::person($name, 'ID: ' . $this->id, $self->portalShippingAgencyProfileUrl($this->id), $imageUrl);
            })->sortable();

        $grid->column('owner_id', __('Owner'))->display(function () use ($self) {
            // التأكد من أن الـ owner موجود قبل الوصول إلى خصائصه
            $name = $this->owner ? $this->owner->name ?? 'Unknown Owner' : 'Unknown Owner';
            $uid = $this->owner ? $this->owner->uid ?? 'N/A' : 'N/A';
            $phone = $this->owner ? $this->owner->phone ?? '-' : '-';
            $path = $this->owner && $this->owner->profile ? \App\Support\Avatar::of($this->owner) : '';
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $showUrl = $this->owner ? $self->portalUserShowUrl($this->owner->id) : null;

            return \Modules\AgencyApp\Admin\Support\GridCells::person($name, 'UID: ' . $uid . ' ' . __('Phone') . ': ' . $phone, $showUrl, $url);
        })->sortable();
    }

    /** Columns the platform's screen adds after the switches (the portals add none). */
    protected function addShippingAgencyColumnsAfterSwitches(Grid $grid): void
    {
    }

    /** Columns the platform's screen adds after the creator (the portals add none). */
    protected function addShippingAgencyColumnsAfterCreator(Grid $grid): void
    {
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(ShippingAgency::findOrFail($id));
        // named fields: an empty Show prints every column of the row - the coins, the old USD columns and the password hash with them
        // (Karam's crawl 11-12, A8). The wallet is the platform screen's alone.
        foreach (['id' => __('ID'), 'name' => __('Agency Name'), 'phone' => __('Phone'), 'app_owner_id' => __('Owner'), 'country_id' => __('Country'), 'status' => __('Status'), 'is_frozen' => __('Is Frozen'), 'created_at' => __('Created At')] as $column => $label) {
            $show->field($column, $label);
        }
        if ($this->shippingAgencyShowsMoney()) {
            $show->field('coins', __('Coins'));
        }
        // a portal that may not write it draws no edit or delete button (the routes are not registered there either)
        if ($this->shippingAgencyPortalIsReadOnly()) {
            $show->panel()->tools(fn ($tools) => $tools->disableEdit()->disableDelete());
        }

        return $show;
    }

    /** The agency's status field: the portals keep it on (a hidden 1), the platform's screen has a switch. */
    protected function shippingAgencyStatusField(Form $form): void
    {
        $form->hidden('status', __('status'))->default(1);
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new ShippingAgency());
        $this->disableFormTools($form);

        // --- الحقول المشتركة ---
        $form->display('ID');

        $form->select('app_owner_id', __('app owner id'))
            ->options(function ($value) {
                $ops2 = [];
                foreach (User::where('id', $value)->get() as $user) {
                    $ops2[$user->id] = $user->uid . '_' . $user->name;
                }
                return $ops2;
            })
            ->ajax($this->ownerSearchAjaxUrl(), 'id', 'name')->rules(array_merge(['required'], $this->shippingOwnerFieldRules($form)));

        $form->text('name', __('name'))->rules('required');
        $this->shippingAgencyStatusField($form);
        $form->text('phone', __('agency whatsApp number'))->attribute('id', 'phone-input');
        $form->url('url', __('url'));
        // is_frozen is a field only on the grid switch's request, and only for
        // a manager holding the same switch permission the grid renders it
        // with; type is pinned in saving(). Neither comes from the edit form.
        if ($this->isFreezeSwitchRequest()) {
            if (!$this->canUseChargerSwitches()) {
                abort(403, __('you dont have permission'));
            }
            $form->hidden('is_frozen');
        }
        $this->additionalCreateHiddenField($form);

        // --- عرض تنبيه لو موجود في السيشن ---
        if (Session::has('show_alert')) {
            $form->html('<script>
                $(document).ready(function () {
                    alert(' . json_encode(__('Please choose the agency type first')) . ');
                });
            </script>');
        }

        $form->html(view('agencyapp::partials.phone-intl')->render());

        // --- الأحداث عند الحفظ ---
        $form->saving(function (Form $form) {

            $form->model()->type = 2;

            if ($this->isFreezeSwitchRequest()) {
                $this->recordFreezeHistoryIfChanged($form);

                return;
            }

            $form->phone_code = request('phone_code');
            $appOwnerId = $form->input('app_owner_id');

            $this->authorizeChargerSwitches($form);

            $this->assignShippingAgencyCountryOnSave($form, $appOwnerId);
        });

        // The explicit half of the root fix in ShippingAgency (the `saving`
        // hook that used to read these two off request() is gone). Every screen
        // reaches this through the same grid switches.
        //
        // $form->input(), not request(): it is the bag prepare() built, so it
        // honours $form->ignore() and matches the rest of this form. Absent key
        // = null = untouched, so an ordinary rename moves neither switch.
        $form->saved(function (Form $form) {
            $form->model()->applyChargerSwitches(
                $form->input('charge_agency'),
                $form->input('appear_charger_agency')
            );
        });

        return $form;
    }

    public function shippingProfile($id, Request $request, Content $content)
    {
        $this->authorizeShippingAgency($id);

        $tab = $request->input('tab', 'charges');

        $agency = Cache::remember("agency_{$id}_v2", 600, function () use ($id) {
            return ShippingAgency::with(['admins', 'owner:id,name,uid'])
                ->select('id', 'name', 'app_owner_id', 'phone', 'coins', 'img')
                ->findOrFail($id);
        });

        $agencyId = $agency->id;

        // the three lists are the agency's money row by row (each charge's amount, each purchase's price): a portal reads none of them
        if (! $this->shippingAgencyShowsMoney()) {
            return $content->title(__('agency profile'))
                ->view('agencyapp::shippingAgencyProfile', ['showsMoney' => false, 'agency' => $agency, 'tab' => null]
                    + array_fill_keys(['resiveds', 'coinLogs', 'charges', 'totalReceive', 'totalSend'], null));
        }

        // the three lists are loaded on every request: the page switches tabs in the browser, without asking for the page again
        $charges = Charge::where('charger_type', 'agency')
            ->where('charger_id', $agencyId);

        $relations = [];
        if ($request->has('filter_by') && $request->filter_by !== null && $request->filter_by !== '') {
            $charges->where('user_type', $request->filter_by);
            $relations[] = $request->filter_by === 'user' ? 'receiverUser' : 'receiverAgency';
        }
        if ($request->has('filter_id') && $request->filter_id !== null && $request->filter_id !== '') {
            $charges->where('user_id', $request->filter_id);
        }
        // the presenter draws both parties of every row: one query per relation for the page, not per row
        $charges->with(array_merge(\Modules\Wallet\Services\Charges\ChargePartyPresenter::pageRelations(), $relations));
        $charges = $charges->latest()->paginate(10, ['*'], 'charges_page');
        \Modules\Wallet\Services\Charges\ChargePartyPresenter::preparePage($charges);

        $resiveds = Charge::where('user_id', $agencyId)
            ->where('user_type', 'agency');
        if ($request->has('sender_type') && $request->sender_type !== null && $request->sender_type !== '') {
            $resiveds->where('charger_type', $request->sender_type);
        }
        if ($request->has('sender_id') && $request->sender_id !== null && $request->sender_id !== '') {
            $resiveds->where('charger_id', $request->sender_id);
        }
        $resiveds = $resiveds->with(array_merge(['sender'], \Modules\Wallet\Services\Charges\ChargePartyPresenter::pageRelations()))
            ->latest()
            ->paginate(10, ['*'], 'resived_page');
        \Modules\Wallet\Services\Charges\ChargePartyPresenter::preparePage($resiveds);

        $coinLogs = CoinLog::where('user_id', $agencyId)
            ->with('shippingAgency')
            ->whereIn('user_type', [ShippingAgency::class, 'shipping_agency'])
            ->latest()
            ->paginate(10, ['*'], 'coins_page');

        $totalReceive = Charge::where('user_id', $agencyId)->where('user_type', 'agency')->sum('amount');
        $totalSend = Charge::where('charger_type', 'agency')->where('charger_id', $agencyId)->sum('amount');

        return $content->title(__('agency profile'))
            ->view('agencyapp::shippingAgencyProfile', ['showsMoney' => true] + compact(
                'agency',
                'resiveds',
                'coinLogs',
                'charges',
                'tab',
                'totalReceive',
                'totalSend'
            ));
    }

    /**
     * What the owner field accepts, as a message on app_owner_id (it was the unique index alone: a user who already owns a charger
     * agency was a 500, a user id that does not exist was stored). The stored owner is accepted unchanged - a rename of an agency whose
     * owner has since moved or gone must not lock the screen. A portal narrows who may be picked through shippingOwnerIsInPortalScope().
     */
    protected function shippingOwnerFieldRules(Form $form): array
    {
        return ['bail', 'integer', 'min:1', function ($attribute, $value, $fail) use ($form) {
            if (blank($value) || (int) $value === (int) $form->model()->app_owner_id) {
                return;
            }

            // ONE answer for "no such user" and "a user this account may not pick": two messages told a manager that an id exists in
            // another country. What is in scope and taken is still said, because that is the manager's own data.
            if (!User::whereKey((int) $value)->exists() || !$this->shippingOwnerIsInPortalScope((int) $value)) {
                $fail(__('agencyapp::dashboard.userNotFound'));

                return;
            }

            $existing = ShippingAgency::where('app_owner_id', (int) $value)
                ->when($form->model()->getKey(), fn ($query, $id) => $query->whereKeyNot($id))
                ->first();

            if ($existing) {
                $fail(__('This user is already an owner of agency: ') . $existing->name);
            }
        }];
    }

    /** Which app users this screen's actor may make a charger-agency owner (the platform's screen: any user). */
    protected function shippingOwnerIsInPortalScope(int $userId): bool
    {
        return true;
    }

    /**
     * Confine a ShippingAgency query (or the grid's model) to what this
     * portal may see.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    abstract protected function constrainShippingAgenciesToPortal($query);

    /** Where the agency-name cell links to (the platform's profile page; a portal answers its own). */
    protected function portalShippingAgencyProfileUrl($id): string
    {
        return route('admin.shipping.agency.profile', ['id' => $id]);
    }

    /** Where the owner card links to. */
    protected function portalUserShowUrl($id): string
    {
        return url("admin/users/{$id}");
    }

    /** select2 ajax endpoint for the app_owner_id field (free users; the endpoint narrows by who is asking, see UserController::userAgencyShipping()). */
    protected function ownerSearchAjaxUrl(): string
    {
        return '/api/search/users5';
    }

    /** How this screen decides the country_id of the agency being saved (the platform's: left as the form sent it). */
    protected function assignShippingAgencyCountryOnSave(Form $form, $appOwnerId): void
    {
    }

    /** The one extra bookkeeping field this portal stamps on creation. */
    protected function additionalCreateHiddenField(Form $form): void
    {
    }
}
