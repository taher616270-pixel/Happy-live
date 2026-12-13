<?php

namespace Modules\AgencyApp\Actions;

use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Entities\EarningPayoutTransaction;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Encore\Admin\Actions\Action;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Helpers\WalletHelper;

class EarningsAction extends Action
{
    public $name;
    public $options = [];
    public $id;
    public $type;

    protected $selector = '.salary_action';

    private const LEDGERS_DISAGREE = 'The earnings records do not match the wallet. Nothing was changed; ask an engineer to check this account.';

    public function __construct($id = 0, $type = 'user')
    {
        $this->id = $id;
        $this->type = $type;
        $this->name = __('cashing');
        $this->options = ['agency' => __('agency'), 'agency_users' => __('agency users')];
        parent::__construct();
    }

    /**
     * laravel-admin dispatches actions through _handle_action_, which the
     * permission middleware skips — without this, any admin holding any
     * write permission could POST this action directly and move money
     * (owner 2026-08-29). Gate it on the same capability the UI checks.
     */
    public function authorize($user, $model = null): bool
    {
        return $user->isRole('developer') || $user->isRole('admin') || $user->can('*');
    }

    /**
     * #603: what an admin may type into the amount box. Empty is allowed only to pay the whole balance
     * (decrement); everything else is a plain decimal of at most two places from 0.01 up - no sign, exponent,
     * hex, spaces or newline, and nothing but a scalar. Same rule as PayEarningsAction::validAmount.
     */
    private function validAmount(mixed $amount): bool
    {
        if ($amount === null || $amount === '') {
            return true;
        }

        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            return false;
        }

        return (bool) preg_match('/^\d{1,12}(\.\d{1,2})?\z/', (string) $amount) && bccomp((string) $amount, '0.01', 2) >= 0;
    }

    /**
     * Pays out (decrement) or gives back (increment) earnings of one user or one host agency.
     *
     * Three ledgers move together and must say the same thing: the wallet (adjustPaid), the monthly
     * target_earnings rows (cut_amount) and the payout log. They used to be written from different numbers: an
     * increment on a wallet that had paid nothing moved nothing in the wallet (adjustPaid clamps) yet wrote
     * cut_amount -500 and a +500 log row, an unknown select_type was stored as free text, and "pay all" logged
     * 0.0000 because the figure was read after the wallet was emptied.
     *
     * So: the direction is validated first; the wallet row is locked and the amount is judged against the LOCKED
     * row; a give-back larger than what was paid is refused, never clamped; the target_earnings rows are lowered
     * only by what they hold, so cut_amount can never go negative; and one transaction holds all three writes
     * with the exact amount that moved.
     */
    public function handle(Request $request)
    {
        $amount = $request->input('amount');
        $direction = $request->input('select_type');
        $type = $request->input('type', 'user');
        // A strict positive integer or nothing: '674abc' used to be cast to 674 by find() and paid user 674.
        $targetId = \App\Support\StrictId::parse($request->input('id'));

        $invalid = ! is_string($direction) || ! in_array($direction, ['increment', 'decrement'], true)
            || ! is_string($type) || ! in_array($type, ['user', 'agency'], true)
            || $targetId === null || $targetId < 1
            || ! $this->validAmount($amount)
            // an empty amount means "the whole balance": there is no whole balance to give back
            || ($direction === 'increment' && ($amount === null || $amount === ''));

        if ($invalid) {
            return $this->response()->error(__('Invalid request data.'))->refresh();
        }

        $amount = ($amount === null || $amount === '') ? null : bcadd((string) $amount, '0', 2);

        try {
            if ($type === 'agency') {
                $agency = Agency::query()->find($targetId);
                if (! $agency) {
                    return $this->response()->error(__('This agency not found'))->refresh();
                }

                \Modules\AgencyApp\Entities\AgencyWallet::firstOrCreate(['agency_id' => $agency->id]);

                $refusal = DB::transaction(function () use ($agency, $amount, $direction) {
                    // This lock makes the verdict (judge) and the monthly rows agree with the wallet. It is NOT what stops a
                    // double payout: that is adjustPaid below (ManagesLedgerWallet::ledgerAdjustPaid locks the wallet row itself,
                    // re-reads what is available under that lock and refuses a payout above it), proven on its own, with this
                    // action out of the way, in LedgerAdjustPaidSerializesItselfTest. Removing this lock still leaves the money safe.
                    $wallet = \Modules\AgencyApp\Entities\AgencyWallet::where('agency_id', $agency->id)->lockForUpdate()->first();
                    $available = (int) $agency->type === 1 ? (string) wallet_available_by_wallet($wallet) : '0.00';
                    $move = $this->judge($direction, $amount, $available, sprintf('%.2f', $wallet->cut_amount ?? 0));
                    if ($move === null) {
                        return 'low balance';
                    }

                    if ($refusal = $this->recordOnMonthlyRows(AgencyTargetEarning::class, 'agency_id', $agency->id, $direction, $move)) {
                        return $refusal;
                    }

                    AgencyWalletHelper::adjustPaid($agency->id, $direction === 'decrement' ? (float) $move : -(float) $move, 'agency_owner', $agency->id);

                    EarningPayoutTransaction::query()->create([
                        'type' => 1,
                        'oid' => $agency->id,
                        'amount' => $direction === 'decrement' ? '-' . $move : $move,
                        't_no' => rand(11111111, 99999999),
                        'note' => 'paid via admin',
                        'payer_id' => auth()->id(),
                        'payer_type' => 0,
                        'transaction_type' => $direction,
                    ]);

                    return null;
                });
            } else {
                $user = User::query()->find($targetId);
                if (! $user) {
                    return $this->response()->error(__('user not found'))->refresh();
                }

                \Modules\Wallet\Entities\UserWallet::firstOrCreate(['user_id' => $user->id]);

                $refusal = DB::transaction(function () use ($user, $amount, $direction) {
                    // This lock makes the verdict (judge) and the monthly rows agree with the wallet. It is NOT what stops a
                    // double payout: that is adjustPaid below (ManagesLedgerWallet::ledgerAdjustPaid locks the wallet row itself,
                    // re-reads what is available under that lock and refuses a payout above it), proven on its own, with this
                    // action out of the way, in LedgerAdjustPaidSerializesItselfTest. Removing this lock still leaves the money safe.
                    $wallet = \Modules\Wallet\Entities\UserWallet::where('user_id', $user->id)->lockForUpdate()->first();
                    $move = $this->judge($direction, $amount, (string) wallet_available_by_wallet($wallet), sprintf('%.2f', $wallet->cut_amount ?? 0));
                    if ($move === null) {
                        return 'low balance';
                    }

                    if ($refusal = $this->recordOnMonthlyRows(UserTargetEarning::class, 'user_id', $user->id, $direction, $move)) {
                        return $refusal;
                    }

                    WalletHelper::adjustPaid($user->id, $direction === 'decrement' ? (float) $move : -(float) $move, 'user', $user->id);

                    EarningPayoutTransaction::query()->create([
                        'type' => 0,
                        'oid' => $user->id,
                        'amount' => $direction === 'decrement' ? '-' . $move : $move,
                        't_no' => rand(11111111, 99999999),
                        'note' => 'paid via admin',
                        'payer_id' => auth()->id(),
                        'payer_type' => 0,
                        'transaction_type' => $direction,
                    ]);

                    return null;
                });
            }

            if ($refusal !== null) {
                return $this->response()->error(__($refusal))->refresh();
            }

            // One line per move: a double press with an explicit amount is two legitimate payouts, and this is
            // what tells them apart afterwards.
            \Log::info('EarningsAction: moved', ['type' => $type, 'target_id' => $targetId, 'direction' => $direction, 'amount' => $amount ?? 'all', 'admin_id' => auth()->id()]);
        } catch (\Modules\Wallet\Exceptions\NotInfMoneyException $exception) {
            // Deliberate, safe, user-facing refusal from WalletHelper/AgencyWalletHelper::adjustPaid().
            return $this->response()->error($exception->getMessage())->refresh();
        } catch (\Exception $exception) {
            // #380: anything else here (a QueryException, a RuntimeException from AgencyWalletHelper's
            // host-agency-type guard, ...) is internal and must be logged, not echoed to the admin.
            \Log::error('EarningsAction: payout failed', [
                'type' => $this->type,
                'target_id' => $request->input('id'),
                'class' => get_class($exception),
                'error' => $exception->getMessage(),
            ]);

            return $this->response()->error(__('api_responses.something_went_wrong'))->refresh();
        }

        return $this->response()->success('success')->refresh();
    }

    /**
     * The amount that really moves, judged against the locked wallet, or null to refuse.
     * decrement: up to what is available (empty = all of it, and nothing available is a refusal, not a 0 row).
     * increment: up to what was paid out so far (the wallet's cut_amount); more than that is refused, not clamped.
     */
    private function judge(string $direction, ?string $amount, string $available, string $paid): ?string
    {
        if ($direction === 'decrement') {
            $move = $amount ?? $available;

            return bccomp($move, '0.01', 2) >= 0 && bccomp($move, $available, 2) <= 0 ? $move : null;
        }

        return bccomp($amount, $paid, 2) <= 0 ? $amount : null;
    }

    /**
     * The monthly target_earnings rows. A payout raises the current month's cut_amount; a give-back lowers rows
     * newest first (year, month, id), each by no more than it holds, so none goes negative.
     *
     * Returns null when done, or the refusal message, with nothing written:
     *  - 'low balance' never happens here for a give-back the wallet allowed; the rows are judged BEFORE the first
     *    write (a `return` from inside DB::transaction() commits what was already written);
     *  - LEDGERS_DISAGREE when the wallet says this much was paid but the rows hold less (or hold sub-cent
     *    remainders that cannot take a two-place amount): the ledgers do not match, an engineer must look.
     *
     * Rows are 4 places, the wallet 2: every sum and subtraction is done at 4 so a row at 5.0051 can never be
     * driven to -0.0049 by a 5.01 give-back.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    private function recordOnMonthlyRows(string $model, string $ownerColumn, int $ownerId, string $direction, string $move): ?string
    {
        if ($direction === 'decrement') {
            $row = $model::firstOrCreate([$ownerColumn => $ownerId, 'month' => date('m'), 'year' => date('Y')], ['cut_amount' => 0]);
            $row->increment('cut_amount', (float) $move);

            return null;
        }

        $rows = $model::where($ownerColumn, $ownerId)->where('cut_amount', '>', 0)
            ->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')->lockForUpdate()->get();

        $held = '0.0000';
        foreach ($rows as $row) {
            $held = bcadd($held, sprintf('%.4f', $row->cut_amount), 4);
        }
        if (bccomp($held, $move, 4) < 0) {
            \Log::warning('EarningsAction: target_earnings rows cannot absorb the wallet cut_amount', [
                'model' => $model, 'owner_id' => $ownerId, 'rows_hold' => $held, 'give_back' => $move,
            ]);

            return self::LEDGERS_DISAGREE;
        }

        $left = bcadd($move, '0', 4);
        foreach ($rows as $row) {
            if (bccomp($left, '0', 4) <= 0) {
                break;
            }
            $hold = sprintf('%.4f', $row->cut_amount);
            $take = bccomp($hold, $left, 4) >= 0 ? $left : $hold;
            $row->update(['cut_amount' => bcsub($hold, $take, 4)]);
            $left = bcsub($left, $take, 4);
        }

        return null;
    }
    public function form()
    {
        $this->hidden('id', __('id'))->attribute('id', 'salary-user-id');
        if ($this->type == 'user') {
            $this->hidden('type', 'type')->value('user');
        } else {
            $this->hidden('type', __('type'))->value('agency');
        }
        $this->text('amount', __('amount'))->help(__('let it empty to pay total'));
        $this->select('select type',__('agencyapp::admin.selectType'))->options(['increment' => __('agencyapp::admin.increment'), 'decrement' => __('agencyapp::admin.decrement')]);
    }

    public function html()
    {
        return '<a href="javascript:void(0);" onclick="putSalary(' . $this->id . ')" class="btn btn-sm btn-success salary_action ">'.__('admin.edit').'</a>
<script>
function putSalary(val) {
  $("#salary-user-id").val(val)
}
</script>
';
    }
}
