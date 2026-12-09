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

class PayEarningsAction extends Action
{
    public $name;
    public $options = [];
    public $id;
    public $type;
  //  public $salary;

    protected $selector = '.salary_pay_action';

    public function __construct($id = 0, $type = 'user',)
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
     * #604: what an admin may type into the amount box, and how often.
     *
     * Empty means "pay the whole balance". Anything else is a plain decimal with at most two
     * places, from 0.01 up: the wallet and the ledgers are two-decimal, so 0.0000001 used to
     * pass `> 0`, move nothing and still answer "success" with a payout row. No sign, exponent,
     * hex, spaces or trailing newline, and nothing but a scalar.
     */
    private function validAmount(mixed $amount): bool
    {
        if ($amount === null || $amount === '') {
            return true;
        }

        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            return false;
        }

        $amount = (string) $amount;

        return (bool) preg_match('/^\d{1,12}(\.\d{1,2})?\z/', $amount) && bccomp($amount, '0.01', 2) >= 0;
    }

    /** Seconds the same payment (same target, same amount, same admin) is refused after it went through. */
    private const REPEAT_WINDOW = 10;

    public function handle(Request $request)
    {
        $amount = $request->input('amount');
        $type = $request->input('type');
        $targetId = $request->input('id');

        if (! $this->validAmount($amount) || ! in_array($type, ['user', 'agency'], true) || ! (is_string($targetId) || is_int($targetId))) {
            return $this->response()->error(__('Invalid request data.'))->refresh();
        }

        $amount = ($amount === null || $amount === '') ? null : bcadd((string) $amount, '0', 2);

        // A double click, or a retry after a slow answer, sends the same payment twice. The
        // wallet lock below makes them take turns; this is what makes the second one stop.
        // Atomic add: whoever sets the key first goes on. Paying the whole balance needs no
        // such key - the second press finds nothing due.
        $repeatKey = null;
        if ($amount !== null) {
            $repeatKey = 'pay-earnings:' . $type . ':' . $targetId . ':' . $amount . ':' . auth()->id();
            if (! \Illuminate\Support\Facades\Cache::add($repeatKey, 1, self::REPEAT_WINDOW)) {
                return $this->response()->error(__('Invalid request data.'))->refresh();
            }
        }

        try {
            // voice-room/meow-live-backend#382: every refusal MUST be decided before anything is
            // written - a `return` from inside DB::transaction() only ends the closure, Laravel
            // commits whatever it already wrote. Here the closure writes nothing until the
            // wallet row is locked and the amount judged against the locked row (#604: the
            // balance used to be read unlocked, before the transaction).
            if ($type === 'user') {
                // #380: findOrFail() leaked a ModelNotFoundException whose default message
                // names the Eloquent model class.
                $user = User::find($targetId);
                if (! $user) {
                    $this->forget($repeatKey);

                    return $this->response()->error(__('user not found'))->refresh();
                }

                \Modules\Wallet\Entities\UserWallet::firstOrCreate(['user_id' => $user->id]);

                $refusal = DB::transaction(function () use ($user, $amount) {
                    $wallet = \Modules\Wallet\Entities\UserWallet::where('user_id', $user->id)->lockForUpdate()->first();
                    $pay = $this->settle((string) wallet_available_by_wallet($wallet), $amount);

                    if ($pay === null) {
                        return 'low balance';
                    }

                    $month = date('m');
                    $year = date('Y');
                    $row = UserTargetEarning::firstOrCreate(['user_id' => $user->id, 'month' => $month, 'year' => $year], ['cut_amount' => 0]);
                    $row->increment('cut_amount', $pay);

                    WalletHelper::adjustPaid($user->id, $pay, 'user', $user->id);

                    EarningPayoutTransaction::query()->create([
                        'type' => 0,
                        'oid' => $user->id,
                        'amount' => '-' . $pay,
                        't_no' => rand(11111111, 99999999),
                        'note' => 'paid via admin',
                        'payer_id' => auth()->id(),
                        'payer_type' => 0,
                        'transaction_type' => 'decrement',
                    ]);

                    return null;
                });
            } else {
                // #380: findOrFail() leaked a ModelNotFoundException whose default message
                // names the Eloquent model class.
                $agency = Agency::find($targetId);
                if (! $agency) {
                    $this->forget($repeatKey);

                    return $this->response()->error(__('This agency not found'))->refresh();
                }

                \Modules\AgencyApp\Entities\AgencyWallet::firstOrCreate(['agency_id' => $agency->id]);

                $refusal = DB::transaction(function () use ($agency, $amount) {
                    $wallet = \Modules\AgencyApp\Entities\AgencyWallet::where('agency_id', $agency->id)->lockForUpdate()->first();
                    $available = (int) $agency->type === 1 ? (string) wallet_available_by_wallet($wallet) : '0.00';
                    $pay = $this->settle($available, $amount);

                    if ($pay === null) {
                        return 'low balance';
                    }

                    $row = AgencyTargetEarning::firstOrCreate(['agency_id' => $agency->id, 'month' => date('m'), 'year' => date('Y')], ['cut_amount' => 0]);
                    $row->increment('cut_amount', $pay);

                    AgencyWalletHelper::adjustPaid($agency->id, $pay, 'agency_owner', $agency->id);

                    EarningPayoutTransaction::query()->create([
                        'type' => 1,
                        'oid' => $agency->id,
                        'amount' => '-' . $pay,
                        't_no' => rand(11111111, 99999999),
                        'note' => 'paid via admin',
                        'payer_id' => auth()->id(),
                        'payer_type' => 0,
                    ]);

                    return null;
                });
            }

            if ($refusal !== null) {
                $this->forget($repeatKey);

                return $this->response()->error(__($refusal))->refresh();
            }
        } catch (\Modules\Wallet\Exceptions\NotInfMoneyException $exception) {
            // Deliberate, safe, user-facing refusal from WalletHelper/
            // AgencyWalletHelper::adjustPaid() - the established safe-message
            // class for this exact case elsewhere in the wallet layer.
            $this->forget($repeatKey);

            return $this->response()->error($exception->getMessage())->refresh();
        } catch (\Exception $exception) {
            // #380: anything else here (a QueryException, a RuntimeException
            // from AgencyWalletHelper's host-agency-type guard, ...) is
            // internal and must be logged, not echoed to the admin.
            $this->forget($repeatKey);
            \Log::error('PayEarningsAction: payout failed', [
                'type' => $type,
                'target_id' => $targetId,
                'class' => get_class($exception),
                'error' => $exception->getMessage(),
            ]);

            return $this->response()->error(__('api_responses.something_went_wrong'))->refresh();
        }

        return $this->response()->success('success')->refresh();
    }

    /**
     * What to pay, as a two-decimal string, or null when nothing can be: the amount typed, or
     * the whole available balance when none was typed. Zero due is a refusal, never a payout
     * row of 0.0000 (#604).
     */
    private function settle(string $available, ?string $amount): ?string
    {
        if (bccomp($available, '0.01', 2) < 0) {
            return null;
        }

        if ($amount === null) {
            return $available;
        }

        return bccomp($amount, $available, 2) > 0 ? null : $amount;
    }

    private function forget(?string $repeatKey): void
    {
        if ($repeatKey !== null) {
            \Illuminate\Support\Facades\Cache::forget($repeatKey);
        }
    }

    public function form()
    {
        $this->hidden('id', __('id'))->attribute('id', 'newvid');
        if ($this->type == 'user') {
            $this->hidden('type', 'type')->value('user');
        } else {
            $this->hidden('type', __('type'))->value('agency');
        }
        $this->text('amount', __('amount'))->help(__('let it empty to pay total'));
    }

    public function html()
    {
        return '<a href="javascript:void(0);" onclick="pu(' . $this->id . ')" class="btn btn-sm btn-primary salary_pay_action ">'.__('agencyapp::admin.pay').'</a>
            <script>
            function pu(val) {
                $("#newvid").val(val)
            }
            </script>
            ';
    }
}
