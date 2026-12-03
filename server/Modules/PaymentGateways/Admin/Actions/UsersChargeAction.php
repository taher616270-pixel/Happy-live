<?php

namespace Modules\PaymentGateways\Admin\Actions;

use Modules\Wallet\Enum\UserCoinLogType;
use App\Helpers\Common;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Illuminate\Support\Str;
use Modules\Wallet\Entities\UserCoinLog;
use App\Models\User;
use App\Http\Middleware\AuthenticateWeb;
use App\Support\Scope\PortalScope;
use Modules\Wallet\Entities\Charge;
use App\Models\Setting;
use Modules\Wallet\Support\ChargeTotal;
use Illuminate\Http\Request;
use Modules\Wallet\Entities\ChargeInvoice;
use Encore\Admin\Facades\Admin;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Encore\Admin\Actions\Action;
use Illuminate\Support\Facades\DB;
use App\Facades\CustomNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Admin\Actions\Concerns\AnnouncesAfterCommit;

/**
 * #578 - who may charge WHOM. The scope check (actorMayReach) runs after the row
 * lock and uses PortalScope::allowsArea(), not Common::filteredAreaIds() like
 * the neighbouring actions: filterCountryIds() reads "[] = unrestricted" and is
 * narrowed by a platform admin's "preview a region" session, so it would either
 * fail open for a tenant with no territory or lock a platform admin out of users
 * outside the region being previewed. Platform accounts (the types /admin owns)
 * are therefore passed first, whatever they preview; every other type is held to
 * its own countries, and a user with no country (0/NULL) is nobody's.
 */
class UsersChargeAction extends Action
{
    use AnnouncesAfterCommit;

    public $name;
    protected $selector = '.charge_action';
    protected $userId;

    public function setUserId($userId): static
    {
        $this->userId = $userId ?? request()->input('userId');
        return $this;
    }

    /**
     * _handle_action_ skips the permission middleware, so hiding the
     * column is not a gate — this action moves money, so it verifies the
     * same capability its UI button checks (owner 2026-08-29).
     */
    public function authorize($user, $model = null): bool
    {
        return $user->can('add-switch-charge-to-user') || $user->can('*');
    }

    /** Coins per press: the one ceiling a manual balance correction has everywhere (the ledger columns hold far more). */
    private const MAX_COINS = \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::ABSOLUTE_MAX_COINS;

    /**
     * What the keyboard types is a number: Arabic-Indic and Persian digits (٩٩٩) are digits, and a thousands separator (, ، ٬ or a space)
     * counts ONLY between groups of exactly three digits (999,999,999). "1,5" or "12,34" is not a thousands grouping and is left as typed, so
     * it is refused (digits only) instead of being read as 15 or 1234. Nothing else is stripped: no padding, no new line.
     */
    public static function normalizeAmount(mixed $raw): mixed
    {
        if (is_int($raw)) {
            return (string) $raw;
        }
        if (! is_string($raw)) {
            return $raw;
        }
        $digits = strtr($raw, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);

        if (preg_match('/^[1-9]\d{0,2}(?:[,،٬ ]\d{3})+\z/u', $digits) === 1) {
            return preg_replace('/[,،٬ ]/u', '', $digits);
        }

        return $digits;
    }

    /**
     * #595: the direction and the size come straight from the request, and the code below
     * derives the sign from them (`-$amount`) - a negative amount flipped a decrement into a
     * credit, an unknown charge_type fell through to a debit, a non-number was a TypeError.
     * Judged before the row is locked, and before anything is written or logged. Returns the reason the operator reads, or null.
     */
    private function refusalOf(Request $request): ?string
    {
        $type = $request->input('charge_type');
        $amount = $request->input('amount');

        if (! is_string($type) || ! in_array($type, ['increment', 'decrement'], true)) {
            return __('Invalid request data.');
        }

        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            return __('paymentgateways::admin.charge_amount_invalid');
        }

        $amount = (string) $amount;

        // a whole number of coins: no sign, fraction, exponent, hex, INF/NAN or spaces (any length: the size is judged next, as digits)
        if (! preg_match('/^[1-9]\d{0,40}\z/', $amount)) {
            return __('paymentgateways::admin.charge_amount_invalid');
        }

        $max = (string) self::MAX_COINS;
        if (strlen($amount) > strlen($max) || (strlen($amount) === strlen($max) && strcmp($amount, $max) > 0)) {
            return __('paymentgateways::admin.charge_amount_over', ['max' => number_format(self::MAX_COINS)]);
        }

        // above the one figure of this feature the press carries the amount typed again (AdminChargeConfirm, every admin charge of payment_gateways)
        if (! \Modules\PaymentGateways\Support\AdminChargeConfirm::confirmed((int) $amount, $request->input(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD))) {
            return \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::confirmationBody('')['message'];
        }

        $key = $request->input('charge_key');
        if ($key !== null && (! is_string($key) || preg_match('/^[A-Za-z0-9:_.|-]{1,191}\z/', $key) !== 1)) {
            return __('Invalid request data.');
        }

        return null;
    }

    public function handle(Request $request)
    {
        $request->merge(['amount' => self::normalizeAmount($request->input('amount'))]);

        if (($refusal = $this->refusalOf($request)) !== null) {
            return $this->response()->error($refusal)->refresh();
        }

        // owner 11-15: a CHARGE asks for no reason; a deduction (a correction of a wrong charge) still says why (owner 11-14), in the admin note
        if ($request->input('charge_type') === 'decrement' && ! \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::reasonIsValid((string) $this->adminNote($request))) {
            return $this->response()->error(__('A reason is required for a coin correction.'))->refresh();
        }

        $userId = $this->userId ?? $request->input('userId');
        $user = $this->getUser($userId);

        if ($user === null) {
            return $this->response()->error(__('User not found'))->refresh();
        }

        return $this->handleUserCharge($request, $user);
    }

    private function getUser($userId)
    {
        return User::where('id', $userId)->first();
    }

    /**
     * #578: the id comes from the request and authorize() only asks for the
     * capability. A platform account (what /admin is for) reaches every user;
     * any other account type is held to its own countries. AuthenticateWeb and
     * the portals' allow-lists keep tenants off this action today - this is the
     * check that still holds if one of them ever lets a tenant through.
     */
    private function actorMayReach(User $user): bool
    {
        $actor = Admin::user();

        if ($actor && AuthenticateWeb::panelOwnsType('admin', $actor->type)) {
            return true;
        }

        // A user with no country (0 / NULL) belongs to no territory: allowsCountry()
        // reads that as the "no country" value and says yes for the [0] scope a
        // tenant with nothing to reach carries, so it is refused here.
        return (int) $user->country_id > 0 && PortalScope::current()->allowsArea($user->country_id);
    }

    /**
     * @throws \Throwable
     */
    private function handleUserCharge(Request $request, User $user)
    {
        $typeCharge = $request->charge_type;

        // The operator types a number of coins and that number is what moves: no price, no rate (owner 2026-11-05).
        $coins = $typeCharge === 'increment' ? (int) $request->amount : -(int) $request->amount;

        $refusal = DB::transaction(function () use ($request, $user, $coins) {
            // #578: the row is locked BEFORE anything is judged about it - who
            // may touch it, whether it covers a debit - so the verdict is about
            // the row the charge is then applied to.
            $locked = User::where('id', $user->id)->lockForUpdate()->first();

            if ($locked === null || ! $this->actorMayReach($locked)) {
                return 'denied';
            }

            $user->setRawAttributes($locked->getAttributes(), true);

            // The operator's own key (optional) makes a repeat of the SAME press a no-op. The key is judged by the ledger
            // wrappers (LedgerKey::replayOf): the same key for another type or amount is an IdempotencyKeyConflict, never a
            // quiet "Success" for a movement that did not happen. $replayed only decides whether the side effects run again.
            $key = $request->input('charge_key');
            $key = is_string($key) && $key !== '' ? $key : null;
            $replayed = $key !== null && UserCoinLog::where('user_id', $user->id)->where('idempotency_key', $key)->exists();

            if (! $replayed && $coins < 0 && $user->coin_balance < abs($coins)) {
                return 'balance';
            }

            // Through the ledger wrappers (CoinCredit / CoinDebit): the balance moves in one statement, and the
            // ledger line (f_wallet__coin_ledger) is written in this same transaction with the admin and the reason.
            // An increase is a sale (admin_charge -> mint_paid), a decrease a correction (admin_adjustment -> burn_adjust).
            $adminId = Admin::user()?->id !== null ? (int) Admin::user()->id : null;
            $reason = $this->adminNote($request);

            try {
                if ($coins > 0) {
                    CoinCredit::credit($user, $coins, UserCoinLogType::ADMIN_CHARGES, null, $key, null, null, $adminId, $reason);
                } else {
                    CoinDebit::charge($user, -$coins, UserCoinLogType::ADMIN_ADJUSTMENT, $key ?? 'admin_charge:' . Str::uuid(), null, $adminId, $reason);
                }
            } catch (IdempotencyKeyConflict) {
                return 'conflict';
            } catch (NotInfMoneyException) {
                return 'balance';
            }

            if ($replayed) {
                return 'replayed';
            }

            $this->createChargeRecord($request, $user, $coins);

            // The charge total (charge level, games rule) counts coins on
            // every recharge path, so it gets coins here too - on BOTH
            // directions. meow-live-backend#255: a decrement used
            // to be excluded from this call entirely, so reversing a mistaken
            // charge put the wallet back but left the user permanently over
            // whatever games/level threshold that charge had unlocked. $coins
            // already carries the right sign either way (negative for a
            // decrement - see $amount above), so the same call handles both;
            // ChargeTotal::add() clamps the total at 0 (GREATEST(0, ...)), so a
            // reversal larger than the user's recorded history floors instead
            // of going negative.
            ChargeTotal::add($user->id, (int) $coins);

            return null;
        });

        if ($refusal === 'replayed') {
            return $this->response()->success('Success')->refresh();
        }

        if ($refusal !== null) {
            return $this->response()->error(match ($refusal) {
                'balance' => __('Insufficient user balance'),
                'conflict' => __('paymentgateways::admin.charge_key_conflict'),
                default => __('admin.deny'),
            })->refresh();
        }

        $title = $typeCharge == 'increment' ? 'Coins Added' : 'Coins Deducted';

        $body = $typeCharge === 'increment'
            ? 'You have received :coins coins from admin.'
            : ':coins coins were deducted from your account by admin.';

        // The coins are committed; the message about them may not decide their
        // fate. This call was unguarded, and it writes an official message and
        // counters, so anything it threw travelled out of handle() and
        // laravel-admin answered the operator "failed" for a credit that had
        // landed -- which is what makes them credit the same user twice.
        //
        // Inline rather than queued: charges() already defers its own Firebase
        // call with ->afterResponse(), and after-response callbacks are run by
        // Application::terminate() -- which a queue worker reaches only when the
        // worker process exits. See AnnouncesAfterCommit::announceInline().
        $this->announceInline('user charge', ['user_id' => $user->id], function () use ($user, $title, $body, $coins) {
            CustomNotification::sendTranslated($user, $title, $body, ['coins' => $coins]);
        });

        // a charge or a deduction above the shared ceiling by a staff member who is not the super admin tells the super admin (the audit is on the rows already)
        if (\Modules\PaymentGateways\Support\UserCoinsAudit::shouldAlert((int) $coins, (bool) Admin::user()?->can('*'))) {
            $userName = (string) \App\Support\Identity\AccountName::of($user, 'User');
            $actor = \App\Support\Identity\AccountName::of(Admin::user(), 'Admin');
            $this->announceAfterCommit('user coins big charge', ['user_id' => $user->id], function () use ($userName, $actor, $coins) {
                \Modules\PaymentGateways\Support\UserCoinsAudit::alert($userName, $actor, (int) $coins);
            });
        }

        return $this->response()->success('Success')->refresh();
    }

    /** The one optional note of the panel's admin (owner 11-15: no reason is asked for a charge); it is shown to panel users only, never to the app. */
    private function adminNote(Request $request): ?string
    {
        $note = $request->input('admin_note');

        return is_string($note) ? (mb_substr(trim($note), 0, 255) ?: null) : null;
    }

    private function createChargeRecord(Request $request, User $user, int $coins)
    {
        $charge = new Charge();
        $charge->charger_id = Auth::id();
        $charge->charger_type = $request->user_type == 'dash' ? 'dash' : 'dash';
        $charge->user_id = $user->id;
        $charge->agency_id =   null;
        $charge->user_type = 'user';
        $charge->amount = $coins;
        $charge->usd = 0; // no price: a coin count is not sold
        $charge->balance_before =  $user->coin_balance  - $coins;
        $charge->admin_note = $this->adminNote($request);
        $charge->save();

        app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $user->id, $coins ?? 0, (int) $charge->id, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_ADMIN_CHARGE);

        if ($request->hasFile('invoice')) {
            $imagePath = Common::upload('invoices', $request->file('invoice'));
        }

        ChargeInvoice::create([
            'charge_id' => $charge->id,
            'user_id' => $user->id,
            'admin_note' => $this->adminNote($request),
            'invoice' => $imagePath ?? '',
            'type' => 'user',
        ]);
    }

    public function form()
    {
        $this->name = __('Charge');
        $this->hidden('userId')->attribute('id', 'vid');
        $this->hidden('charge_key')->attribute('id', 'charge_key_field');
        $this->select('charge_type', __('paymentgateways::admin.charge_direction'))->options(['increment' => __('paymentgateways::admin.charge_add'), 'decrement' => __('paymentgateways::admin.charge_deduct')])->default('increment');
        // no `integer` rule: the library would answer a typed 999,999,999 or ٩٩٩ with its own English line before handle() runs; handle() reads the number and says why it refuses it
        $this->text('amount', __('paymentgateways::admin.charge_coin_count'))
            ->help(__('paymentgateways::admin.charge_coin_count_help'));
        $this->text('admin_note', __('paymentgateways::admin.admin_note'))
            ->help(__('paymentgateways::admin.admin_note_help'));

        $this->text(\Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::CONFIRM_FIELD, __('paymentgateways::admin.confirm_amount'))
            ->help(__('paymentgateways::admin.confirm_amount_help', ['max' => number_format(\Modules\PaymentGateways\Support\AdminChargeConfirm::CONFIRM_ABOVE)]));

        $this->image('invoice', __('invoice'));

        $this->hidden('amount_type')->value(1);
    }

    /** what the grid library runs when the row button is clicked: the row's id goes into the modal form */
    public function actionScript()
    {
        // a fresh key every time the modal opens: a second press of the same open form is a repeat, not a second charge
        return "$('#vid').val(data.pickId);"
            . "$('#charge_key_field').val('ac' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12) + Math.random().toString(36).slice(2, 12));";
    }

    public function html()
    {
        $title = __('paymentgateways::dashboard.add_coins');

        $html = '';

        if (Admin::user()->can('add-switch-charge-to-user') || Admin::user()->can('*')) {
            $html .= GridCells::picker((int) $this->userId, $title, 'charge_action');
        }

        return $html;
    }
}
