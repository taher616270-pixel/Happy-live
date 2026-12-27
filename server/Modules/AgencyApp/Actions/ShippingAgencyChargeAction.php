<?php

namespace Modules\AgencyApp\Actions;

use Modules\Wallet\Enum\UserTypeEnum;
use App\Helpers\Common;
use Modules\Wallet\Entities\ChargeInvoice;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Encore\Admin\Actions\Action;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Owner top-up of a SHIPPING AGENCY wallet, rendered as the add-coins button on
 * each row of the charge-agencies grid.
 *
 * Coins-only, and the credit goes to agencies.coins — the agency entity — so
 * re-linking the agency owner account can never move money. The move itself
 * lives in ShippingAgencyCoinsEngine::ownerAdjustAgency (locked, atomic,
 * ledgered); this class only resolves the target, validates the input and
 * records the admin note/invoice. Mirrors RegionWalletChargeAction.
 *
 * Owner-only by design (see the gate in handle/html): the shipping hierarchy
 * funds agencies through the country sale to a charge agency, and this button is the
 * owner's deliberate override of that path, not a capability to delegate.
 */
class ShippingAgencyChargeAction extends Action
{
    public $name;
    protected $selector = '.shipping_agency_charge_action';
    protected $agencyId;

    public function setAgencyId($agencyId): static
    {
        $this->agencyId = $agencyId ?? request()->input('agencyId');

        return $this;
    }

    /**
     * @throws \Throwable
     */
    /**
     * _handle_action_ skips the permission middleware, so hiding the
     * column is not a gate — this action moves money, so it verifies the
     * same capability its UI button checks (owner 2026-08-29).
     */
    public function authorize($user, $model = null): bool
    {
        return $user->can('*');
    }

    public function handle(Request $request)
    {
        // _handle_action_ is excluded from the admin Permission middleware, so
        // the capability MUST be enforced here, not only on button visibility.
        if (!Admin::user()->can('*')) {
            return $this->response()->error(__('Permission denied'));
        }

        $agencyId = (int) ($this->agencyId ?? $request->input('agencyId'));
        $agency = ShippingAgency::find($agencyId);
        if (!$agency) {
            return $this->response()->error(__('This agency not found'))->refresh();
        }

        if (filter_var($request->amount, FILTER_VALIDATE_INT) === false || (int) $request->amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => [__('validation.integer', ['attribute' => __('Amount')])],
            ]);
        }
        if (!in_array($request->charge_type, ['increment', 'decrement'], true)) {
            throw ValidationException::withMessages([
                'charge_type' => [__('This value is not allowed')],
            ]);
        }

        // one owner press above AdminChargeConfirm::CONFIRM_ABOVE (the one figure of every admin charge, 1e9; the wallet's own 1e12 is for its corrections) needs `confirm_amount` equal to the amount, and says why
        if (! \Modules\PaymentGateways\Support\AdminChargeConfirm::confirmed((int) $request->amount, $request->input(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD))) {
            throw ValidationException::withMessages([
                \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD => [\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::confirmationBody('')['message']],
            ])->status(422);
        }
        // owner 11-15: a top-up asks for no reason, only the one optional "Admin note" (panel users read it, the app never gets it); a deduction
        // (a correction of a wrong top-up) still says why in it, 10 characters at least (UsersChargeAction's rule)
        $note = $this->adminNote($request);
        if ($request->charge_type === 'decrement' && ! \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::reasonIsValid((string) $note)) {
            throw ValidationException::withMessages([
                'admin_note' => [__('A reason is required for a coin correction.')],
            ]);
        }

        $coins = $request->charge_type === 'decrement'
            ? -(int) $request->amount
            : (int) $request->amount;

        try {
            $charge = app(ShippingAgencyCoinsEngine::class)
                ->ownerAdjustAgency($agency, $coins, Auth::id(), $note, $request->input(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD));
        } catch (\Illuminate\Database\QueryException $e) {
            // #380: QueryException extends RuntimeException in PHP, so the
            // catch below also matched a genuine DB failure (not just
            // ownerAdjustAgency()'s deliberate, safe RuntimeException
            // refusals) and forwarded its raw SQL error text to the admin.
            \Log::error('ShippingAgencyChargeAction: DB failure adjusting agency wallet', [
                'agency_id' => $agency->id,
                'error' => $e->getMessage(),
            ]);
            return $this->response()->error(__('api_responses.something_went_wrong'))->refresh();
        } catch (\RuntimeException $e) {
            return $this->response()->error($e->getMessage())->refresh();
        }

        if ($request->hasFile('invoice')) {
            $imagePath = Common::upload('invoices', $request->file('invoice'));
        }

        ChargeInvoice::create([
            'charge_id' => $charge->id,
            'user_id' => $agency->id,
            'admin_note' => $note,
            'invoice' => $imagePath ?? '',
            'type' => UserTypeEnum::AGENCY,
        ]);

        return $this->response()->success('Success')->refresh();
    }

    /** The one optional note of the panel's admin, trimmed and at most 255 characters; anything that is not text is no note (as UsersChargeAction) */
    private function adminNote(Request $request): ?string
    {
        $note = $request->input('admin_note');

        return is_string($note) ? (mb_substr(trim($note), 0, 255) ?: null) : null;
    }

    public function form(): void
    {
        $this->name = __('Charge');
        $this->hidden('agencyId')->attribute('id', 'shipping_agency_vid');

        $this->select('charge_type', __('Charge Type'))
            ->options(['increment' => __('increment'), 'decrement' => __('decrement')])
            ->default('increment');

        $this->text('amount', __('Amount'))
            ->rules('required|integer|gt:0')
            ->addElementClass('price-input')
            ->help(__('Coins'));

        $this->text(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD, __('confirm amount'))
            ->help(__('Only for an amount above the ceiling for one correction: type the same amount again.'));

        $this->text('admin_note', __('agencyapp::admin.admin_note'))
            ->help(__('agencyapp::admin.admin_note_help'));

        $this->select('form', __('add invoice'))
            ->options([
                0 => __('no'),
                1 => __('yes'),
            ])
            ->attribute(['id' => 'shipping-agency-invoice-select']);

        $this->text('invoice', __('invoice'))
            ->attribute([
                'id' => 'shipping-agency-invoice-field',
                'type' => 'file',
                'accept' => 'image/*',
                'style' => 'padding: 10px; background: transparent; border: 2px dashed var(--border-strong); border-radius: 12px; cursor: pointer; color: var(--text-muted);',
            ]);
    }

    public function html(): string
    {
        if (!Admin::user()->can('*')) {
            return '';
        }

        $title = __('agencyapp::dashboard.add_coins');
        $chargeReports = __('Charge reports');
        // The agency's own profile already lists every incoming charge under
        // its "received" tab — including these owner top-ups, which land there
        // by virtue of the ledger row. So the reports button points at that
        // tab rather than duplicating the report as a new page.
        $reportUrl = route('admin.shipping.agency.profile', ['id' => (int) $this->agencyId]) . '?tab=resived';

        $html = '<a href="javascript:void(0);" onclick="shippingAgencyChargePu(' . (int) $this->agencyId . ')" class="shipping_agency_charge_action btn btn-sm btn-success">'
            . htmlspecialchars($title) .
            '</a>';

        $html .= '&nbsp;&nbsp;';

        $html .= '<a href="' . htmlspecialchars($reportUrl) . '" class="shipping_report btn btn-sm btn-danger">'
            . htmlspecialchars($chargeReports) .
            '</a>';

        $html .= <<<HTML
            <script>
            function shippingAgencyChargePu(val) {
                $("#shipping_agency_vid").val(val);
            }

            function toggleShippingAgencyInvoiceField() {
                var selected = $('#shipping-agency-invoice-select').val();
                $('#shipping-agency-invoice-field').closest('.form-group').toggle(selected === '1');
            }

            $(document).off('change', '#shipping-agency-invoice-select').on('change', '#shipping-agency-invoice-select', toggleShippingAgencyInvoiceField);
            $(document).on('shown.bs.modal', function() {
                setTimeout(toggleShippingAgencyInvoiceField, 100);
            });
            toggleShippingAgencyInvoiceField();
            </script>
            HTML;

        return $html;
    }
}
