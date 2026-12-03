<?php

namespace Modules\PaymentGateways\Http\Controllers\Panel;

use App\Admin\Controllers\MainController;
use App\Admin\Grid\KitCell;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\User;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Support\FeatureModels;
use App\Support\LocalizedText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Contracts\ChargeAgencyGrants;
use Modules\PaymentGateways\Entities\ShippingAgency;

/**
 * The charge agencies, made and run by the admin: the list, a new agency (its owner is typed by the UID the admin sees, and the agency
 * keeps the owner's users.id), and the coin charge. The two switches (on/off and the trusted mark) are on the list rows, each with its
 * own permission, and are never part of the form: a new agency starts ON and not trusted. Trust is only a mark (it is never a condition
 * of selling), and an agency is never deleted, only switched off.
 */
class ChargeAgenciesController extends MainController
{
    use HasResourceActions;

    public $permission_name = 'charge-agency';

    public const STATUS_PERMISSION = 'switch-status-charge-agency';

    public const TRUSTED_PERMISSION = 'switch-trusted-charge-agency';

    public function title()
    {
        return __('paymentgateways::admin.charge_agencies');
    }

    /** @return array{0: ShippingAgency, 1: ?JsonResponse} the agency the admin may touch, or the refusal */
    private function agencyForSwitch(string $permission, mixed $id, Request $request): array
    {
        $user = Admin::user();
        if ($user === null || ! $user->can($permission)) {
            return [new ShippingAgency(), response()->json(['message' => __('Permission denied!')], 403)];
        }
        $areas = Common::filteredAreaIds();
        $agency = ShippingAgency::query()->when($areas, fn ($q) => $q->whereIn('country_id', $areas))->find((int) $id);
        if ($agency === null) {
            return [new ShippingAgency(), response()->json(['message' => __('Not found')], 404)];
        }
        $asked = $request->input('enable');
        if (! is_scalar($asked) || ! in_array((string) $asked, ['0', '1'], true)) {
            return [new ShippingAgency(), response()->json(['message' => __('Invalid request data.')], 422)];
        }

        return [$agency, null];
    }

    /** POST charge-agency/{id}/status (enable=0|1): the on/off switch of a row; the answer is the stored state */
    public function switchStatus(Request $request, $id): JsonResponse
    {
        [$agency, $refusal] = $this->agencyForSwitch(self::STATUS_PERMISSION, $id, $request);
        if ($refusal !== null) {
            return $refusal;
        }
        $agency->status = (int) $request->input('enable');
        $agency->save();

        return response()->json(['status' => true, 'message' => __('Success'), 'value' => (int) $agency->fresh()->status]);
    }

    /** POST charge-agency/{id}/trusted (enable=0|1): the trusted mark of a row; the answer is the stored state */
    public function switchTrusted(Request $request, $id): JsonResponse
    {
        [$agency, $refusal] = $this->agencyForSwitch(self::TRUSTED_PERMISSION, $id, $request);
        if ($refusal !== null) {
            return $refusal;
        }
        $agency->applyChargerSwitches((int) $request->input('enable'), null);

        return response()->json(['status' => true, 'message' => __('Success'), 'value' => app(ChargeAgencyGrants::class)->isGranted((int) $agency->id) ? 1 : 0]);
    }

    private function rowSwitch(string $kind, int $agencyId, bool $on, string $permission, string $label): string
    {
        $allowed = Admin::user() !== null && Admin::user()->can($permission);

        return KitCell::toggle($on, admin_url('charge-agency/' . $agencyId . '/' . $kind), $label, 'enable', 'POST', ! $allowed);
    }

    protected function grid()
    {
        $grid = new Grid(new ShippingAgency());
        $areas = Common::filteredAreaIds();
        $hasCountry = FeatureModels::has('country');
        $grid->model()
            ->when($areas, fn ($q) => $q->whereIn('country_id', $areas))
            ->with(['owner:id,name,uid', 'owner.profile:id,user_id,avatar'])
            ->when($hasCountry, fn ($q) => $q->with('country'))
            ->orderByDesc('id');
        $grid->disableExport();

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();
            $filter->where(function ($query) {
                $query->where('name', 'like', '%' . $this->input . '%')->orWhere('id', $this->input);
            }, __('Agency name or id'));
            $filter->where(function ($query) {
                $query->whereIn('app_owner_id', User::query()->where('uid', $this->input)->select('id'));
            }, __('paymentgateways::admin.charge_agency_owner_uid'));
        });

        $trusted = array_flip(app(ChargeAgencyGrants::class)->grantedIds());

        $self = $this;
        $grid->column('id', __('ID'));
        $grid->column('name', __('Agency'))->display(fn ($name) => e($name));
        $grid->column('owner', __('paymentgateways::admin.charge_agency_owner'))->display(fn () => $this->owner ? app(UserPresenter::class)->adminUserCard($this->owner) : '');
        if ($hasCountry) {
            $grid->column('country_id', __('country'))->display(fn () => $this->country ? e(LocalizedText::of($this->country, 'name')) : '-');
        }
        $grid->column('coins', __('paymentgateways::admin.coin_count'))->display(fn ($coins) => number_format((int) $coins));
        $grid->column('status', __('status'))->display(fn () => $self->rowSwitch('status', (int) $this->id, (bool) $this->status, self::STATUS_PERMISSION, __('paymentgateways::admin.agency_status_switch')));
        $grid->column('trusted', __('paymentgateways::admin.trusted_mark'))->display(fn () => $self->rowSwitch('trusted', (int) $this->id, isset($trusted[$this->id]), self::TRUSTED_PERMISSION, __('paymentgateways::admin.trusted_switch')));
        // the add-coins column is the platform admin's capability: an account without it does not see the column at all (the report link keeps its own permission)
        if (ChargeAction2::mayChargeDirectly(\Encore\Admin\Facades\Admin::user()) || \Encore\Admin\Facades\Admin::user()?->can('charge-report-switch-coin-recharge')) {
            $grid->column('wallet_actions', __('paymentgateways::dashboard.add_coins'))->display(function () {
                return (new ChargeAction2())->setAgencyId($this->id)->render();
            })->style('white-space: nowrap;');
        }

        $this->extendGrid($grid);
        $grid->actions(function ($actions) {
            $actions->disableDelete();
            $actions->disableView();
        });

        return $grid;
    }

    protected function form()
    {
        $form = new Form(new ShippingAgency());
        $this->disableFormTools($form);
        $form->tools(fn (Form\Tools $tools) => $tools->disableDelete());

        $mine = request()->route('charge_agency');
        $currentOwner = $mine ? ShippingAgency::query()->whereKey((int) $mine)->value('app_owner_id') : null;

        $form->text('name', __('name'))->rules('required|string|max:255');
        // the owner is picked by the UID the admin can see (the kit's user picker: the UID is typed, the person is shown, users.id is posted in
        // app_owner_id and checked again against the typed UID by the PanelUser rule); the agency keeps users.id, never the UID
        $form->html(function () use ($currentOwner) {
            return \Illuminate\Support\Facades\Blade::render(
                '<x-panel.field :label="$label" for="app_owner_id" :hint="$hint" :error="$error" :required="true"><x-panel.user-picker name="app_owner_id" id="app_owner_id" :selected="$selected" :placeholder="$placeholder" :required="true" /></x-panel.field>',
                [
                    'label' => __('paymentgateways::admin.charge_agency_owner'),
                    'hint' => __('paymentgateways::admin.charge_agency_owner_help'),
                    'placeholder' => __('paymentgateways::admin.charge_agency_owner_placeholder'),
                    'selected' => $currentOwner,
                    // a refused save comes back to this page with the typed values; the reason is shown under the field
                    'error' => session('errors')?->first('app_owner_id'),
                ]
            );
        }, '');
        // the agency's country: a country account sells coins only to an agency of its own country (ShippingScopeHelper), so an agency with no country can never be sold to
        if (FeatureModels::has('country')) {
            $countryModel = FeatureModels::of('country');
            $areas = Common::filteredAreaIds();
            $form->select('country_id', __('country'))
                ->options(function () use ($countryModel, $areas) {
                    return $countryModel::query()
                        ->where('status', 1)
                        ->when($areas, fn ($q) => $q->whereIn('id', $areas))
                        ->get()
                        ->mapWithKeys(fn ($country) => [$country->id => LocalizedText::of($country, 'name')])
                        ->all();
                })
                ->rules(['required', 'integer', Rule::exists((new $countryModel())->getTable(), 'id')->where('status', 1)]);
        }
        $form->ignore(['app_owner_id', 'app_owner_id_uid']);

        $form->saving(function (Form $form) use ($mine) {
            // the picker's pair (the id and the UID typed beside it) must name the same user, and that user may own one agency only
            $check = \Illuminate\Support\Facades\Validator::make(request()->all(), ['app_owner_id' => ['required', new \App\Admin\Rules\PanelUser()]]);
            if ($check->fails()) {
                // saved before the UID lookup finished (or an id posted by hand): the page says so and keeps what was typed
                admin_toastr(__('paymentgateways::admin.charge_agency_owner_pick'), 'error');

                return back()->withInput()->withErrors(['app_owner_id' => __('paymentgateways::admin.charge_agency_owner_pick')]);
            }
            $ownerId = (int) request()->input('app_owner_id');
            $taken = ShippingAgency::withTrashed()->where('app_owner_id', $ownerId)->when($mine, fn ($q) => $q->where('id', '!=', (int) $mine))->exists();
            if ($taken) {
                admin_toastr(__('paymentgateways::admin.charge_agency_owner_taken'), 'error');

                return back()->withInput()->withErrors(['app_owner_id' => __('paymentgateways::admin.charge_agency_owner_taken')]);
            }
            $form->model()->app_owner_id = $ownerId;
            if (! $form->isEditing()) {
                $form->model()->status = 1; // a new agency starts ON; the row switch turns it off
            }
        });

        return $form;
    }
}
