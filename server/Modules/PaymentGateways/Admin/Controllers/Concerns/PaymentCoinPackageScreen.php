<?php

namespace Modules\PaymentGateways\Admin\Controllers\Concerns;

use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Support\BatchIds;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Modules\PaymentGateways\Support\GatewayActivation;
use Modules\PaymentGateways\Support\GatewaySecrets;
use App\Admin\Support\PanelSlots;
use App\Helpers\CacheHelper;

/**
 * The recharge-gateway rows (payment_coins) of ONE package type: the platform's two screens (PaymentCoinController for the users'
 * recharge centre, ShippingAgencyPaymentCoinController for the charging agents') are this one copy and differ in a permission, a title
 * and the package type they own - they were two files that were the same method for method, and each fix had to be written twice.
 *
 * The package_type this screen owns. Its permission set was split off from payment-coin on 2026-09-01 so the owner could grant one
 * screen without the other -- but the split only renamed the gate, it never scoped the rows. Every per-id action still resolved a
 * bare PaymentCoin::find($id), so a role holding only one of the two permissions could open /admin/<the other screen>/{id} with an
 * id belonging to the OTHER package_type and edit, toggle or delete it. Same hole in both screens, in both directions. Scoping the
 * lookup to this screen's package_type is what actually enforces the split; it takes nothing away, because the grid here never
 * listed any other package_type in the first place.
 */
trait PaymentCoinPackageScreen
{
    /** 'user' or 'shipping_agency': the package_type of the rows this screen owns. */
    abstract protected function packageType(): string;

    abstract protected function screenTitle(): string;

    /**
     * Owner 2026-11-08: a closed gateway stays in the list (it is opened again from here whenever its keys and its coin packages are
     * complete), so the users' page opens on "All"; the scopes only narrow it to the open or the closed ones. The agents' page lists every row.
     */
    protected function hasStatusScopes(): bool
    {
        return false;
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title($this->screenTitle())
            ->body($this->grid()));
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
        $this->findScoped($id);

        return parent::show($id, $content
            ->title($this->screenTitle())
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
        $row = $this->findScoped($id);

        // the page is opened with this screen's edit grant and saves through the settings route (edit-settings): it asks for both, so nobody
        // sees a form it cannot save
        if (! Admin::user()->can('*')) {
            Permission::check('edit-settings');
        }
        $card = $this->gatewaySettingsCard($row);

        // one form, one Save: the gateway's card (its switch, keys and settings). The row's title is its internal key and its picture is the
        // add-on's own logo, so there is nothing else to edit; a row whose gateway is not installed has no card and keeps the plain form
        return parent::edit($id, $content
            ->title($this->screenTitle())
            ->body($card !== '' ? $card : $this->form(false)->edit($id)));
    }

    /**
     * The card that holds the keys, the settings and the switch of the gateway of this row: the fields come from the gateway's own add-on
     * (the 'payment_gateways.edit_form' slot, keyed by the gateway type), so this feature names no gateway.
     */
    private function gatewaySettingsCard(PaymentCoin $row)
    {
        // a row whose gateway has no installed driver (a gateway that was removed) has nothing behind it: no card
        if (app(\Modules\PaymentGateways\Services\GatewayRegistry::class)->find((string) $row->type) === null) {
            return '';
        }

        $slot = PanelSlots::get('payment_gateways.edit_form', (string) $row->type);
        $settings = CacheHelper::cacheSettings();
        $settings = is_array($settings) ? $settings : $settings->pluck('value', 'key')->toArray();

        return view('payment_gateways::edit.gateway_settings', [
            'row' => $row,
            'settings' => $settings,
            'formView' => $slot['view'] ?? null,
            'missing' => GatewayActivation::missing($row),
        ]);
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title($this->screenTitle())
            ->body($this->form()));
    }

    private function findScoped($id)
    {
        $found = null;
        BatchIds::each($id, function ($one) use (&$found) {
            $found = PaymentCoin::where('package_type', $this->packageType())->findOrFail($one);
        });

        return $found;
    }

    public function update($id)
    {
        $this->findScoped($id);

        return parent::update($id);
    }

    public function destroy($id)
    {
        // the vendor gets the canonical batch, never the raw string.
        $id = BatchIds::normalize($id);

        $this->findScoped($id);

        return parent::destroy($id);
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new PaymentCoin());
        $grid->model()->where('package_type', $this->packageType());

        if ($this->hasStatusScopes()) {
            $grid->filter(function (Grid\Filter $filter) {
                $filter->scope('all', __('All'))->asDefault();
                $filter->scope('active', __('Active'))->where('status', 1);
                $filter->scope('inactive', __('Inactive'))->where('status', 0);
            });
        }

        $sellsPackages = $this->packageType() === GatewayActivation::USERS;
        $packages = $sellsPackages
            ? \Modules\PaymentGateways\Entities\Coin::query()->selectRaw('payment_gateway_id, count(*) as open_packages')
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 0))->groupBy('payment_gateway_id')->pluck('open_packages', 'payment_gateway_id')
            : collect();

        $grid->column('id', __('paymentgateways::admin.id'));
        $grid->column('title', __('title'))->display(function ($title) {
            $key = 'paymentgateways::admin.' . $title;

            return e(\Illuminate\Support\Facades\Lang::has($key) ? __($key) : $title);
        });
        $grid->column('photo', __('image'))->image('', 50);

        if ($sellsPackages) {
            $grid->column('open_packages', __('paymentgateways::admin.open_packages'))->display(fn () => (int) ($packages[$this->id] ?? 0));
        }

        $permission = $this->permission_name;
        $grid->column('status', __('status'))->display(function () use ($permission) {
            return \Modules\PaymentGateways\Admin\Controllers\Concerns\GatewayRowCells::state($this, $permission);
        });

        $grid->column('readiness', __('paymentgateways::admin.readiness'))->display(function () {
            return \Modules\PaymentGateways\Admin\Controllers\Concerns\GatewayRowCells::readiness($this);
        });

        $grid->column('gateway_actions', __('paymentgateways::admin.actions'))->display(function () use ($permission, $sellsPackages) {
            return \Modules\PaymentGateways\Admin\Controllers\Concerns\GatewayRowCells::actions($this, $permission, $sellsPackages);
        });
        $grid->disableActions();
        $grid->disableCreateButton();
        $this->extendGrid($grid);
        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show($this->findScoped($id));

        $show->field('id', __('Id'));
        $show->field('title', __('Title'));
        $show->field('photo', __('Photo'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    /** @param bool $withStatus false on the edit page, where the card of the gateway holds the switch (the list's switch posts the status here) */
    protected function form(bool $withStatus = true)
    {
        $form = new Form(new PaymentCoin());
        $this->disableFormTools($form);

        $form->text('title', __('Title'))
            ->creationRules(['required', "unique:payment_coins,title,{{id}}"])
            ->updateRules(['required', "unique:payment_coins,title,{{id}}"]);

        $form->image('photo', __('Photo'));

        // The field must be declared for the value to survive at all -
        // Form::prepareInsert() drops any column that has no field behind it -
        // but a hidden input is client-supplied, so it decides nothing. The
        // saving hook below is what actually fixes the package_type.
        $form->hidden('package_type')->default($this->packageType());

        // a charging agency gets coins by a transfer the admin approves, never by itself (owner 2026-11-18): its rows are manual transfers, the transfer
        // details are plain text the agent copies, and no automatic gateway is opened for it
        if ($this->packageType() === 'shipping_agency') {
            $form->textarea('description', __('paymentgateways::admin.transfer_details'))->rules('nullable|string|max:2000');
            $form->hidden('type');
        }

        // findScoped() scopes read/edit/delete to this screen's package_type.
        // Create was the one door it did not cover: whatever package_type the
        // request carried went straight in, so a role holding only one of the two
        // permissions could author a row on the OTHER screen - the exact
        // separation the 2026-09-01 permission split was written to create. The
        // screen owns its package_type on every path.
        $form->saving(function (Form $form) {
            $form->package_type = $this->packageType();

            if ($this->packageType() === 'shipping_agency') {
                // the type is never the client's: a new row is a manual transfer, an old row keeps what it is, and only a manual transfer may be opened
                $kept = $form->model()->exists ? (string) $form->model()->type : 'manual_transfer';
                $form->type = $kept;
                if ($kept !== 'manual_transfer' && (int) $form->model()->status !== 1 && GatewaySecrets::isOn($form->status)) {
                    return response()->json(['status' => false, 'message' => __('paymentgateways::admin.agency_gateway_manual_only')], 422);
                }
            }

            // a row made here has no type and no package: it starts closed, whatever the switch says
            if (! $form->model()->exists) {
                $form->status = 0;
            }

            // closed -> open is refused while the gateway's keys or settings are unsaved, or (the users' gateways) no coin package is open in it.
            $coin = $form->model();
            if ((int) $coin->status !== 1 && GatewaySecrets::isOn($form->status)) {
                if (! GatewaySecrets::isCanonicalOn($form->status)) {
                    return response()->json(['status' => false, 'message' => __('validation.in', ['attribute' => 'status'])], 422);
                }

                // a row that does not exist yet has no package and no id to send the admin to: only its keys are asked
                $refusal = $coin->exists
                    ? GatewayActivation::refusal($coin)
                    : (($missing = GatewaySecrets::missingFor((string) $coin->type)) !== [] ? GatewaySecrets::missingMessage($missing) : null);

                if ($refusal !== null) {
                    return response()->json([
                        'status' => false,
                        'message' => $refusal,
                        'complete_url' => $coin->exists ? GatewayActivation::completeUrl($coin) : null,
                    ], 422);
                }
            }
        });

        $status = [
            'on' => ['value' => 1, 'text' => __('paymentgateways::admin.state_open'), 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => __('paymentgateways::admin.state_closed'), 'color' => 'default'],
        ];
        if ($withStatus) {
            $form->switch('status', __('status'))->states($status)->default(0);
        }

        $form->saved(function (Form $form) {
            if ((int) $form->model()->status === 1) {
                GatewayActivation::closeIfEmpty((int) $form->model()->id);
            }
        });

        return $form;
    }
}
