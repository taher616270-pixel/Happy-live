<?php

namespace Modules\PaymentGateways\Admin\Actions;

use Modules\Wallet\Entities\Charge;
use App\Helpers\Common;
use App\Models\Setting;
use Illuminate\Http\Request;
use Modules\Wallet\Entities\ChargeInvoice;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Support\AgencyCoinsAudit;
use Encore\Admin\Facades\Admin;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Encore\Admin\Actions\Action;
use Encore\Admin\Admin as Script;
use App\Facades\CustomNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Admin\Actions\Concerns\AnnouncesAfterCommit;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;

class ChargeAction2 extends Action
{
    use AnnouncesAfterCommit;

    public $name;
    protected $selector = '.charge_action';
    protected $agencyId;

    public function setAgencyId($agencyId): static
    {
        $this->agencyId = $agencyId;
        return $this;
    }

    /**
     * _handle_action_ skips the permission middleware, so hiding the
     * column is not a gate — this action moves money, so it verifies the
     * same capability its UI button checks (owner 2026-08-29).
     */
    public function authorize($user, $model = null): bool
    {
        return self::mayChargeDirectly($user);
    }

    /**
     * The platform admin charges an agency directly (owner 2026-11-16), by a capability of its own: the one the country and region
     * accounts hold (add-switch-coin-recharge, their sale down the chain) is not enough, and neither is an account of another panel.
     */
    public static function mayChargeDirectly($user): bool
    {
        return $user !== null
            && \App\Http\Middleware\AuthenticateWeb::panelOwnsType('admin', $user->type ?? null)
            && ($user->can('payment_gateways.add-coins-charge-agency') || $user->can('*'));
    }

    /** Coins per press: the owner top-up ceiling the engine enforces (same as UsersChargeAction). */
    private const MAX_COINS = ShippingAgencyCoinsEngine::OWNER_TOP_UP_MAX_COINS;

    /**
     * #620: the direction and the size come straight from the request and the code derived the sign from them
     * (`-$amount`): a negative amount turned a decrement into a credit, an unknown charge_type fell through to a debit,
     * a non-number was a TypeError. Judged before anything is read or written.
     */
    private function validInput(Request $request): bool
    {
        $type = $request->input('charge_type');
        $amount = $request->input('amount');

        if (! is_string($type) || ! in_array($type, ['increment', 'decrement'], true)) {
            return false;
        }
        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            return false;
        }

        // a whole number of coins: no sign, fraction, exponent, hex, INF/NAN or spaces
        $amount = (string) $amount;
        if (! preg_match('/^[1-9]\d{0,15}\z/', $amount)) {
            return false;
        }

        return (int) $amount <= self::MAX_COINS;
    }

    public function handle(Request $request)
    {
        if (! self::mayChargeDirectly(Admin::user())) {
            return $this->response()->error(__('you dont have permission'))->refresh();
        }
        if (! $this->validInput($request)) {
            return $this->response()->error(__('Invalid request data.'))->refresh();
        }
        if (! \Modules\PaymentGateways\Support\AdminChargeConfirm::confirmed((int) $request->input('amount'), $request->input(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD))) {
            return $this->response()->error(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::confirmationBody('')['message'])->refresh();
        }
        if ($request->input('charge_type') === 'decrement' && ! \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::reasonIsValid((string) $this->adminNote($request))) {
            return $this->response()->error(__('A reason is required for a coin correction.'))->refresh();
        }
        $agency = $this->getAgency($request->agency_id);
        if (!$agency) {
            return $this->response()->error(__('paymentgateways::api_responses.agency'))->refresh();
        }
        if (!Common::isAreaInAdminScope($agency->country_id)) {
            return $this->response()->error(__('you dont have permission'))->refresh();
        }
        if ($agency->is_frozen == 1) {
            return $this->response()->error(__('frozen'))->refresh();
        }
        return $this->handleAgencyCharge($request, $agency);
    }


    /** the one optional note of the admin (a deduction needs a reason in it); panel users see it, the app never does */
    private function adminNote(Request $request): ?string
    {
        $note = $request->input('admin_note');

        return is_string($note) ? (mb_substr(trim($note), 0, 255) ?: null) : null;
    }

    private function getAgency($agencyId)
    {
        return ShippingAgency::where("id", $agencyId)->first();
    }

    private function handleAgencyCharge(Request $request, ShippingAgency $agency)
    {
        $increment = $request->input('charge_type') === 'increment';

        // The operator types a number of coins and that number is what moves: no price, no rate (owner 2026-11-05).
        $magnitude = (int) $request->input('amount');
        $coins = $increment ? $magnitude : -$magnitude;

        // No catch here: the service refuses with a plain RuntimeException in words the operator may read, and a database
        // failure is a QueryException - which SafeHandleController (#591) answers with a generic toast and a log line, and
        // which a catch of RuntimeException here would have shown verbatim (QueryException extends RuntimeException).
        $charge = app(ShippingAgencyCoinsEngine::class)->panelChargeAgency(
            $agency,
            $coins,
            '0',
            (int) Auth::id(),
            function (Charge $charge) use ($request, $agency) {
                // the receipt the admin was handed is optional; the charge itself is on the row with the admin who pressed it
                if ($request->hasFile('receipt')) {
                    ChargeInvoice::create([
                        'charge_id' => $charge->id,
                        'user_id' => $agency->id,
                        'invoice' => Common::upload('invoices', $request->file('receipt')),
                        'type' => 'agency',
                    ]);
                }
            },
            AgencyCoinsAudit::of($request, Auth::user()) + ['note' => $this->adminNote($request)]
        );

        // a big add or any deduction by a staff member who is not the super admin tells the super admin (the audit is on the row already)
        $windows = $coins > 0 ? AgencyCoinsAudit::windows((int) $charge->charger_id, (int) $agency->id) : ['admin' => 0, 'agency' => 0];
        if (AgencyCoinsAudit::shouldAlert($coins, (bool) Admin::user()?->can('*'), $windows['admin'], $windows['agency'])) {
            $agencyName = (string) $agency->name;
            $actor = \App\Support\Identity\AccountName::of(Auth::user(), 'Admin');
            $this->announceAfterCommit('agency coins adjusted', ['agency_id' => $agency->id], function () use ($agencyName, $actor, $coins) {
                AgencyCoinsAudit::alert($agencyName, $actor, $coins);
            });
        }

        if ($request->charge_type == "increment") {
            // This announcement used to be the last statement INSIDE the
            // transaction above. CustomNotification ends in a Firebase POST
            // (Common.php:1316), so a dead FCM host rolled the charge back --
            // coins, ledger row and invitation commission together -- and told
            // the operator the charge had failed. Measured 2026-09-07.
            //
            // Ids and scalars only, re-read on the worker: the closure is
            // serialized, so a Request cannot travel and a captured model would
            // carry the state it had before the write.
            $agencyId = $agency->id;
            $admin = \App\Support\Identity\AccountName::of(Auth::user(), 'Admin');
            $chargedAmount = $request->amount;

            $this->announceAfterCommit('agency charge', ['agency_id' => $agencyId], function () use ($agencyId, $admin, $chargedAmount, $coins) {
                $agency = ShippingAgency::find($agencyId);

                if (!$agency || !$agency->owner) {
                    return;
                }

                // chargeAction() reads exactly one property off its second
                // argument, ->amount, and only when $coins is 0.
                app(\Modules\PaymentGateways\Services\ChargeNotifier::class)->chargeAction($agency->owner, (object) ['amount' => $chargedAmount], $admin, $agency, $coins);
            });
        }

        return $this->response()->success('Success')->refresh();
    }



    public function form()
    {
        $this->hidden('agency_id')->attribute(['id' => 'vid']);

        $this->select('charge_type', __('paymentgateways::admin.charge_direction'))
            ->options([
                'increment' => __('paymentgateways::admin.charge_add'),
                'decrement' => __('paymentgateways::admin.charge_deduct'),
            ])
            ->default('increment');

        $this->text('amount', __('paymentgateways::admin.charge_coin_count'))
            ->help(__('paymentgateways::admin.charge_coin_count_help'))->rules('required|integer|gt:0');

        $this->text('admin_note', __('paymentgateways::admin.admin_note'))->help(__('paymentgateways::admin.admin_note_help'));

        $this->text(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD, __('paymentgateways::admin.confirm_amount'))->help(__('paymentgateways::admin.confirm_amount_help', ['max' => number_format(\Modules\PaymentGateways\Support\AdminChargeConfirm::CONFIRM_ABOVE)]));

        $this->image('receipt', __('paymentgateways::admin.receipt'))->help(__('paymentgateways::admin.receipt_help'));

        $this->hidden('amount_type')->value(1);
    }


    /** what the grid library runs when the row button is clicked: the row's id goes into the modal form */
    public function actionScript()
    {
        return "$('#vid').val(data.pickId);";
    }

    function html()
    {
        $title = __('paymentgateways::dashboard.add_coins');
        $shippingReports = __('Charge reports');
        $url = url('admin/charge-reports/' . $this->agencyId);

        // the add-coins button is the admin's alone; the report link below keeps its own permission
        $html = self::mayChargeDirectly(Admin::user()) ? GridCells::picker((int) $this->agencyId, $title, 'charge_action') : '';

        if (Admin::user()->can('charge-report-switch-' . 'coin-recharge') || Admin::user()->can('*')) {
            $html .= GridCells::reportLink($url, $shippingReports);
        }

        return $html;
    }
}
