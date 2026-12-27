<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use Modules\AgencyApp\Actions\ChangeUsersAgencyAction;
use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyPortalTrait;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyFreezeHistory;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Observers\AgencyObserver;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Carbon\Carbon;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Http\Request as req;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use App\Admin\Controllers\MainController;

/** the agency form: its fields (the agencies split, card 9: moved verbatim out of AgencyController) */
trait AgencyFormBuilder
{
    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new Agency());

        $this->disableFormTools($form);

        $this->addHiddenFields($form);
        $this->addMainFields($form);
        $this->addPhoneFields($form);
        $this->addSavingLogic($form);
        $this->addSavedLogic($form);
        $this->addFooter($form);

        return $form;
    }

    protected function addHiddenFields(Form $form)
    {
        $form->hidden('type', __('type'))->default(1);
        $form->hidden('is_frozen', __('is_frozen'))->default(0);
        if (!self::holdsSuspendSwitch()) {
            $form->ignore(['is_frozen']);
        }
    }

    protected function addMainFields(Form $form)
    {
        $form->display('ID');

        if (!$form->isEditing()) {
            $form->row(function ($row) {
                $this->addBdField($row, false);
                $row->width(12)->select('app_owner_id', __('app owner id'))->options($this->ownerOptions())->ajax('/api/search/users3', 'id', 'name')->rules(['bail', 'required', 'integer', 'min:1', 'exists:users,id']);
                $row->width(12)->text('name', __('agency name'))->rules('required');
                $row->width(12)->switch('status', __('status'));
            });
        } else {
            $form->row(function ($row) {
                $this->addBdField($row, true);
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
                    ->options($this->ownerOptions(true))
                    ->config('placeholder', __('No owner - select a user to assign'))
                    ->ajax('/api/search/users3', 'id', 'name')
                    // MySQL rounds '<id>.6' into the bigint column: the next
                    // user would become the owner (#128 review).
                    ->rules(['bail', 'nullable', 'integer', 'min:1', 'exists:users,id'])
                    ->help(__('Leave empty to keep this agency without an owner.'));
                $row->width(12)->text('name', __('agency name'))->rules('required');
                $row->width(12)->switch('status', __('status'));
            });
        }
    }

    /**
     * The BD box of the platform admin's agency form (owner 11-16): picked from the BDs that exist - searched by name, the BD's user ID or
     * the BD number, listed as soon as it opens - never a number typed blind. The BD belongs to the BD add-on: without it there is no box and
     * the agency is saved with no BD. With it the box must be filled: no agency without a BD, and no default BD (owner 11-24). Whatever is
     * posted must name a BD that exists (the add-on answers; this feature never reads its table).
     */
    private function addBdField($row, bool $editing): void
    {
        if (! \Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled()) {
            return;
        }
        $answers = app(\Modules\AgencyApp\Support\AgencyBdAnswers::class);

        // config() before ajax(): ajax() bakes the select2 config into its script at once
        $row->width(12)->select('bd_id', __('agency_form_bd'))
            ->options($this->bdOptions($editing))
            ->config('minimumInputLength', 0)
            ->config('placeholder', __('agency_form_bd_placeholder'))
            ->ajax('/api/search/users-bd2', 'id', 'name')
            ->rules([
                'required',
                'regex:/\A[1-9][0-9]{0,18}\z/',
                function (string $attribute, $value, \Closure $fail) use ($answers): void {
                    if ($value !== null && $value !== '' && ! $answers->exists((string) $value)) {
                        $fail(__('agency_form_bd_not_found'));
                    }
                },
            ], ['required' => __('agencyapp::dashboard.an_agency_needs_a_bd'), 'regex' => __('agency_form_bd_not_found')])
            ->help(__('agency_form_bd_required'));
    }

    // bdOptions()/ownerOptions() dropped (#348) - the $editing param here did
    // nothing (unused in the closure body on both sides), otherwise identical
    // to AgencyPortalTrait's copies. Inherited from there now.

    protected function addPhoneFields(Form $form)
    {
        $form->row(function ($row) {
            $row->width(9)->text('phone', __('agency whatsApp number'))
                ->rules('required')
                ->attribute('id', 'phone-input')
                ->attribute('maxlength', 12)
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
}
