<?php

namespace Modules\PaymentGateways\Services;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Exception;
use App\Models\User;
use App\Helpers\Common;
use Modules\Wallet\Support\ChargeTotal;
use Modules\Wallet\Support\ConvertRates;
use Modules\PaymentGateways\Exceptions\AgencyWalletFrozenRefused;
use Modules\PaymentGateways\Exceptions\ChargePriceRefused;
use Modules\PaymentGateways\Exceptions\ReceiverBalanceFull;
use Modules\Wallet\Exceptions\BalanceCeilingExceeded;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Support\HostAgencyWallet;
use Modules\PaymentGateways\Support\DollarWallet;
use Modules\PaymentGateways\Support\HostAgencies;
use Modules\PaymentGateways\Support\UserEarnings;
use Illuminate\Support\Facades\DB;
use App\Domain\Repositories\UserRepository;
use Modules\Wallet\Repositories\ChargeRepository;
use Modules\PaymentGateways\Http\Resources\GeneralUserResource;
use Modules\PaymentGateways\Repositories\ShippingAgencyRepository;
use Modules\PaymentGateways\Http\Resources\GeneralAgencyResource;

class ChargeRepoService
{
    public function __construct(
        private readonly ChargeRepository $chargeRepository,
        private readonly UserRepository $userRepository,
        private readonly ShippingAgencyRepository $shippingAgencyRepository
    ) {}

    public function create(array $data)
    {
        return $this->chargeRepository->create($data);
    }

    /**
     * The salary a transfer is paid from must exist before anything is written (#647, #639): a user with no salary row was
     * a null dereference, and a missing row would have credited the receiver while nobody was cut. A refusal in words, never a 500
     * and never free coins.
     *
     * @throws Exception
     */
    private function assertSalaryToCut(User $fromUser): void
    {
        if (! UserEarnings::hasRow((int) $fromUser->id)) {
            throw new Exception(__('wallet::api_responses.insufficient_balance'));
        }
    }

    /** the dollars of a transfer as the one figure the price and the cut both use: whole cents, truncated like the price always was */
    private static function dollars(mixed $usd): string
    {
        $plain = is_float($usd) ? sprintf('%.10F', $usd) : trim((string) $usd);
        if (! preg_match('/\A\d{1,7}(\.\d+)?\z/D', $plain)) {
            throw new ChargePriceRefused(__('paymentgateways::api_responses.invalid_amount'));
        }

        return bcadd($plain, '0', 2);
    }

    /**
     * Whose dollars are these. The payer is NEVER read from a request: the host (kind user) is the person who presses, so a payer that is not the actor is refused
     * (anyone could otherwise cut the earnings of another); the kind agency has no caller and is refused. Any other kind (the BD...) is an account of a pot a feature
     * registered, and the CALLER (the endpoint of that feature) works out the payer id on the server from the token and checks that the actor is its owner, before it calls here.
     * The host also needs his earnings row, or nobody could be cut (#647).
     */
    private function assertCanPay(string $payerKind, int $payerId, User $actor): void
    {
        if ($payerKind === 'user') {
            if ($payerId !== (int) $actor->id) {
                throw new \LogicException('chargeFor: the host pays his own dollars only (the payer is the person who presses)');
            }
            $this->assertSalaryToCut($actor);

            return;
        }
        if ($payerKind === 'agency') {
            throw new \LogicException('chargeFor: the kind agency has no caller: nobody may name an agency as the payer');
        }
        if ($payerId <= 0 || ! \Modules\Wallet\Support\DollarPots::has($payerKind)) {
            throw new Exception(__('wallet::api_responses.insufficient_balance'));
        }
    }

    /**
     * The coin ledger's line of a conversion of dollars (the dollars leg: payer -, burn +, fee +), written once the charge row exists (its id is the reference), for any
     * kind of payer. Null when the ledger is off, or its shadow write failed: the coins then go the way they always went.
     */
    private function recordConversion(string $payerKind, int $payerId, mixed $charge, string|float|int $usd, int $coins, array $price, string $destination, ?int $receiverUserId = null): ?string
    {
        if (! \App\Support\FeatureCalls::has('wallet.record_usd_to_coin') || ! $charge || ! isset($charge->id)) {
            return null;
        }
        $txn = \App\Support\FeatureCalls::call('wallet.record_usd_to_coin', null, $payerKind, $payerId, bcadd(is_float($usd) ? sprintf('%.10F', $usd) : (string) $usd, '0', 2), $coins, (string) $price['rate_n'], (int) $price['bp'], $destination, 'charge', (string) $charge->id, null, $receiverUserId);

        return is_string($txn) ? $txn : null;
    }

    /** the sender's row is locked first: the price is read and the dollars are cut from the same moment, inside the transaction of the transfer */
    private function lockSender(User $from): void
    {
        User::query()->whereKey($from->id)->lockForUpdate()->value('id');
    }

    /** @return array{coins:int,rate_n:int,bp:int} */
    private function priceOf(string $dollars, string $destination): array
    {
        $priced = ConvertRates::coinsForUsd($dollars, $destination);
        if ($priced === null) {
            throw new ChargePriceRefused(__('paymentgateways::api_responses.service_unavailable'));
        }
        if ($priced['coins'] < 1) {
            throw new ChargePriceRefused(__('paymentgateways::api_responses.invalid_amount'));
        }

        return $priced;
    }

    /** the price the transfer was made at is written on its row (rate_n = N, convert_bp = the percent in basis points), so a report reads what was true then */
    private function writePrice(mixed $charge, ?array $price): void
    {
        if ($price === null || ! $charge || ! isset($charge->id)) {
            return;
        }
        $set = [];
        if (\App\Support\SchemaProbe::hasColumn('charges', 'rate_n')) {
            $set['rate_n'] = $price['rate_n'];
        }
        if (\App\Support\SchemaProbe::hasColumn('charges', 'convert_bp')) {
            $set['convert_bp'] = $price['bp'];
        }
        if ($set !== []) {
            DB::table('charges')->where('id', $charge->id)->update($set);
        }
    }

    /**
     * Dollars of the sender's earnings to coins for a user (or for himself). The coins are worked out HERE, inside the transaction, after the sender's
     * row is locked, from the dollars alone: the figure a caller computed before is not trusted. Returns the price it was made at.
     *
     * @return array{coins:int,rate_n:int,bp:int}
     */
    public function chargeTo(User $fromUser, User $toUser, $usd)
    {
        return $this->chargeFor('user', (int) $fromUser->id, $fromUser, $toUser, $usd);
    }

    /**
     * ONE execution of "dollars to coins for a user (or for himself)" for every kind of payer that has a dollar pot (DollarPots): the host (kind user), the
     * agency, the BD. `$actor` is the person in the app who presses it: the sender of the charge row, the one whose row is locked first, the one a notice goes to.
     * The kind `user` is the host exactly as it has always been (the earnings cut and the wallet cut); any other kind is cut from its pot (DollarPots::cut).
     * Runs inside the transaction of its caller, like chargeTo always did.
     *
     * @return array{coins:int,rate_n:int,bp:int}
     */
    public function chargeFor(string $payerKind, int $payerId, User $actor, User $toUser, $usd)
    {
        $chargeType = 'user';
        $dollars = self::dollars($usd);
        $destination = (int) $actor->id === (int) $toUser->id ? ConvertRates::SELF : ConvertRates::USER;

        $this->assertCanPay($payerKind, $payerId, $actor);

        try {
            $this->lockSender($actor);
            $priced = $this->priceOf($dollars, $destination);
            $coins = $priced['coins'];

            if ($payerKind === 'user') {
                UserEarnings::cut($payerId, $dollars);
            }
            $this->charge($actor, $toUser, $chargeType, $coins, $dollars, false, $priced, $payerKind, $payerId);

            // #910: ChargeTotal::add stays with the charge (one unit); the achievement and the invitation commission are side effects that
            // run once the charge has committed, and their failure is logged instead of undoing / misreporting a charge that stands
            \App\Support\AfterCommit::guarded(function () use ($toUser, $coins) {
                app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $toUser->id, $coins ?? 0, 0, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_EARNINGS_CONVERSION);
            }, 'chargeTo: charge side effects failed after a committed charge', ['user_id' => $toUser->id, 'coins' => $coins]);
            ChargeTotal::add($toUser->id, $coins);

            return $priced;
        } catch (ChargePriceRefused | ReceiverBalanceFull $e) {
            \DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            \DB::rollBack();
            throw new Exception('An error occurred, please try again later');
        }
    }

    /**
     * Dollars of the sender's earnings to coins for a charge agency. The coins are worked out from the dollars alone, once to judge (before the try, so
     * a refusal keeps its words) and again inside the transaction after the sender's row is locked (the figure that is written); the sender is cut what
     * those coins cost (#639).
     *
     * @return array{coins:int,rate_n:int,bp:int,cost:string}
     */
    public function chargeToAgency(User $fromUser, ShippingAgency $toAgency, $usd)
    {
        return $this->chargeToAgencyFor('user', (int) $fromUser->id, $fromUser, $toAgency, $usd);
    }

    /** the same one execution for a charge agency as the receiver (see chargeFor): `$actor` is the person who presses it and the one a notice goes to */
    public function chargeToAgencyFor(string $payerKind, int $payerId, User $actor, ShippingAgency $toAgency, $usd)
    {
        $chargeType = 'user';

        $this->agencyCoinsForUsd($usd);
        $this->assertCanPay($payerKind, $payerId, $actor);

        try {
            $this->lockSender($actor);
            try {
                [$coins, $cost, $priced] = $this->agencyCoinsForUsd($usd);
            } catch (Exception $e) {
                throw new ChargePriceRefused($e->getMessage());
            }

            if ($payerKind === 'user') {
                UserEarnings::cut($payerId, $cost);
            }

            $this->chargeAgencyNew($actor, $toAgency, $chargeType, $coins, $cost, false, $priced, $payerKind, $payerId);

            // the dollars that were really cut ($cost: what the floored coins are worth) travel with the price, so the notice says what the sender paid
            return $priced + ['cost' => $cost];
        } catch (ChargePriceRefused | ReceiverBalanceFull $e) {
            \DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            \DB::rollBack();

            throw new Exception('An error occurred, please try again later');
        }
    }

    public static function isUserId(mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/\A[1-9]\d{0,18}\z/', (string) $value) === 1;
    }

    /**
     * The old door of the charge agent (POST agencies/charge_co_for_users, kept for the apps already in the stores): coins of HIS AGENCY to a person, the
     * owner himself included. Owner 2026-11-21: a wallet spends its own balance only, so this is the very execution of the agency's transfer to a person
     * (processUserCharge): the agency's coins are cut, the charge row names the agency as the payer and the owner as the one who pressed, the commission
     * and the charge level are those of a sale of the agency. It used to cut the owner's personal coins.
     *
     * @return array{0: User, 1: int|null} the receiver and the id of the charge row
     */
    public function sendMoney(User $sender, $toUserId, $count)
    {
        // One whole number, judged before any lookup or lock and used for everything below (#634): a fraction was
        // compared as given and cut raw from the sender while the receiver was credited the same fraction.
        if ((! is_string($count) && ! is_int($count)) || ! preg_match('/\A[1-9]\d{0,15}\z/', (string) $count)
            || (int) $count > self::MAX_AGENCY_TRANSFER) {
            throw new Exception(__('paymentgateways::api_responses.invalid_amount'));
        }
        $count = (int) $count;


        $agency = $this->shippingAgencyRepository->findAgencyByOwnerId($sender->id, 1);
        if (! $agency || $agency->status === 0) {
            throw new Exception(__('paymentgateways::api_responses.canNotCharge'));
        }

        if ($agency->is_frozen === 1) {
            throw new AgencyWalletFrozenRefused(__('paymentgateways::api_responses.frozen_agency'));
        }

        // users.id and nothing else: the number shown on a card (uid, a worn special id) is for finding a person, never for acting on one
        $userReceiver = self::isUserId($toUserId) ? User::find((int) $toUserId) : null;
        if (! $userReceiver) {
            throw new Exception('this user not found');
        }

        // the agency row is locked and its coins judged again under the lock inside processUserCharge: two sends at once cannot both spend the same coins
        $charge = DB::transaction(fn () => $this->processUserCharge($agency, $userReceiver, $count, (int) $sender->id));

        return [$userReceiver, $charge?->id];
    }

    public function getChargeUserHistory($userId, $type, $by_date = null, $chargeType = null, $searchKey = null)
    {
        return app(\Modules\PaymentGateways\Services\ChargeHistory::class)->getChargeUserHistory($userId, $type, $by_date, $chargeType, $searchKey);
    }

    public function chargeDollarForOwner(User $sender, $toUserId, $count)
    {
        try {

            $receiver = self::isUserId($toUserId) ? User::find((int) $toUserId) : null;
            if (! $receiver) {
                throw new Exception('this user not found');
            }
            if (\Modules\PaymentGateways\Support\EarningsTransfer::blocked($receiver)) {
                throw new Exception('paymentgateways::api.freez_charge_user');
            }

            $agency = HostAgencies::findActive($sender->agency_id);
            if (! isset($agency)) {
                throw new Exception(__('your agency not found'));
            } // Your agency stopped call the administrator

            if ($agency->is_frozen === 1) {
                throw new AgencyWalletFrozenRefused(__('paymentgateways::api_responses.frozen_agency'));
            }

            if ($agency->status === 0 || $agency->app_owner_id !== $sender->id) {
                throw new Exception(__('paymentgateways::api_responses.canNotCharge'));
            }

            // #1045 P3-2: the wallet is cut a plain two-place figure and the user gets the whole coins that exact figure buys
            // (cut to the cent, never rounded up); the old float product paid 1005 coins for a 1.00 cut at rate 1000.
            $plain = is_float($count) ? sprintf('%.10F', $count) : trim((string) $count);
            if (! preg_match('/\A\d{1,7}(\.\d+)?\z/', $plain)) {
                throw new Exception(__('paymentgateways::api_responses.invalid_amount'));
            }
            $count = (float) bcadd($plain, '0', 2);
            if ($count < 0.01) {
                throw new Exception(__('paymentgateways::api_responses.invalid_amount'));
            }

            $salary = $agency->salary;

            if ($salary < $count) {
                throw new Exception('Low Balance');
            }

            // the one price: usd x N x the conversion percent of the destination (owner 2026-11-13): the owner charging himself = SELF, anyone else = USER;
            // no percent set = no price (it used to fall back to 1 coin per dollar)
            $destination = (int) $receiver->id === (int) $sender->id ? \Modules\Wallet\Support\ConvertRates::SELF : \Modules\Wallet\Support\ConvertRates::USER;
            $priced = \Modules\Wallet\Support\ConvertRates::coinsForUsd(bcadd($plain, '0', 2), $destination);
            if ($priced === null) {
                throw new Exception(__('paymentgateways::api_responses.service_unavailable'));
            }
            $numDi = $priced['coins'];
            if ($numDi < 1) {
                throw new Exception(__('paymentgateways::api_responses.invalid_amount'));
            }

            return DB::transaction(function () use ($agency, $receiver, $numDi, $count, $salary) {
                // C1 fix (2026-08-30, moved to the agency's own wallet 2026-08-31):
                // الرصيد القابل للصرف لوكالة المضيفين صار في agency_wallets (getSalaryAttribute
                // → المتاح من محفظة الوكالة)، لا محفظة المالك الشخصية. adjustPaid يخصم
                // من محفظة الوكالة تحت قفل صف + يعيد التحقق من الرصيد المتاح + يكتب
                // AgencyWalletLog، وهو نفس الأداة التي يستخدمها PayEarningsAction.
                HostAgencyWallet::adjustPaid($agency->id, $count, 'host_agency_charge', $receiver->id);

                $charge = $this->charge(sender: $agency, receiver: $receiver, chargeType: 'host_agency', amount: $numDi, usd: $count, transferred: true);

                return [$receiver, $numDi, $salary, $charge?->id];
            });
        } catch (Exception $e) {
            // Rethrown as-is: re-wrapping in a bare Exception disguised a
            // QueryException as a user-facing message (#144).
            throw $e;
        }
    }

    public function chargeDollarForOwner_to_agency(User $sender, $receiverid, $count)
    {

        try {

            $receiver = \Modules\PaymentGateways\Helpers\ShippingAgencyHelper::search($receiverid);

            if (! $receiver) {
                throw new Exception('this  not found');
            }

            if ($receiver->is_frozen === 1) {
                throw new Exception(__('paymentgateways::api_responses.frozen_agency'));
            }

            // Owner decision (2026-08-31): a shipping agency's wallet is coins-only,
            // with no dollar balance or dollar path whatsoever. The sender's own
            // agency is therefore resolved through the host-only repository, same
            // as chargeDollarForOwner() — a shipping-agency owner has no host
            // Agency row here and is rejected below by the "agency not founded" check.
            $agency = HostAgencies::findActive($sender->agency_id);
            if (! isset($agency)) {
                throw new Exception('agency not founded');
            }
            if ($agency->is_frozen === 1) {
                throw new AgencyWalletFrozenRefused(__('paymentgateways::api_responses.frozen_agency'));
            }

            if ($agency->status === 0 || $agency->app_owner_id !== $sender->id) {
                throw new Exception(__('paymentgateways::api_responses.canNotCharge'));
            }

            $salary = $agency->salary;

            if ($salary < $count) {
                throw new Exception('Low Balance');
            }

            // whole coins from a plain two-place figure, and the agency's wallet is cut what they cost (#639)
            [$numDi, $count] = $this->agencyCoinsForUsd($count);
            if ($salary < $count) {
                throw new Exception('Low Balance');
            }

            return DB::transaction(function () use ($agency, $receiver, $numDi, $count, $salary) {
                // C1 fix (2026-08-30, moved to the agency's own wallet 2026-08-31):
                // adjustPaid debits the agency's OWN wallet under a row lock and
                // re-validates the available balance, instead of the old blind
                // agency_target_earnings increment that never actually decremented any
                // spendable balance (money printing).
                HostAgencyWallet::adjustPaid($agency->id, $count, 'host_agency_charge_agency', $receiver->id);

                $this->chargeAgency(sender: $agency, receiver: $receiver, chargeType: 'host_agency', amount: $numDi, usd: $count, transferred: true);

                return [$receiver, $numDi, $salary];
            });
        } catch (Exception $e) {
            // Rethrown as-is (mirrors chargeDollarForOwner() above, #144): wrapping
            // in a bare Exception here used to disguise the agency wallet's
            // RuntimeException (agency wallet type check) and any QueryException
            // as a safe, user-facing message once it reached the controller.
            throw $e;
        }
    }

    public function charge($sender, User $receiver, $chargeType, $amount, $usd = null, $transferred = false, ?array $price = null, string $payerKind = 'user', ?int $payerId = null)
    {

        if ($chargeType === 'user' && $payerKind !== 'user') {
            // a payer of another kind (the BD...) is cut from its own dollar pot, inside this transaction (DollarPots::cut locks it first)
            \Modules\Wallet\Support\DollarPots::cut($payerKind, (int) $payerId, bcadd(is_float($usd) ? sprintf('%.10F', $usd) : (string) $usd, '0', 2));
        } elseif ($chargeType === 'user') {
            DollarWallet::storeTransaction(
                $sender->id,
                'cut',
                $usd,
                'user_transaction',
                'transfer_to_user',
                ['receiver_id' => $receiver->id],
                'charge_to_user'

            );
        }
        // #1045 P3-1: the credit and its line together, "before" read from the balance the UPDATE landed on (the old
        // $receiver->coin_balance could be stale). CoinCredit also settles the model, the new_gift flag and the caches.
        $amount = (int) $amount; // coins are whole numbers; every caller already passes one
        $viaPot = $price !== null && $chargeType === 'user' && $usd !== null;

        // a coin count handed between people has no price: the dollars column is only filled by the paths that really moved dollars
        $usd ??= 0;

        $data = [
            'charger_id' => $sender->id,
            'charger_type' => $chargeType,
            'user_id' => $receiver->id,
            'user_type' => 'user',
            'amount' => $amount,
            'amount_type' => 2,
            'usd' => $usd,
            'is_used_transferred' => $transferred,
            'action_user_id' => auth()->user()->id,
        ];
        $charge = $this->create($data);
        $this->writePrice($charge, $price);

        // a conversion of dollars: its ledger line first (the charge's id is its reference), then the coins against it (mint_dollar, still the user's app_charge line);
        // without the ledger line (the ledger is off) the coins go the way they always went
        $txn = $viaPot ? $this->recordConversion($payerKind, (int) ($payerId ?? $sender->id), $charge, $usd, $amount, $price, (int) $sender->id === (int) $receiver->id ? ConvertRates::SELF : ConvertRates::USER, (int) $receiver->id) : null;
        try {
            if ($txn !== null && \App\Support\FeatureCalls::has('wallet.credit_coins')) {
                \App\Support\FeatureCalls::call('wallet.credit_coins', null, $receiver, $amount, 'usd-charge', 'usd_to_coin:' . $payerKind . ':charge:' . $charge->id . ':coin');
            } else {
                CoinCredit::credit($receiver, $amount, UserCoinLogType::APP_CHARGE);
            }
        } catch (BalanceCeilingExceeded) {
            // the receiver's balance is full: a clear refusal (the callers roll the whole charge back, so nothing is cut from the sender)
            throw new ReceiverBalanceFull(__('paymentgateways::api_responses.receiver_balance_full'));
        }

        return $charge;
    }

    public function chargeAgencyNew(User $sender, ShippingAgency $receiver, $chargeType, $amount, $usd = null, $transferred = false, ?array $price = null, string $payerKind = 'user', ?int $payerId = null)
    {
        $type = $receiver->owner?->user_type ?? '';

        // This leg cuts the sender's dollar earnings, so the dollars are the caller's figure (chargeToAgency worked them out);
        // a missing one is refused, never guessed from a rate.
        if ($usd === null) {
            throw new Exception(__('paymentgateways::api_responses.invalid_amount'));
        }

        // the engine that owns agencies.coins: row locked, overflow and sign checked, whole coins only (#639)
        $before = app(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction((int) $receiver->id, $this->wholeCoins($amount));

        if ($payerKind === 'user') {
            DollarWallet::storeTransaction(
                $sender->id,
                'cut',
                (float) $usd,
                'user_transaction',
                'transfer_to_agency',
                ['agency_id' => $receiver->id],
                'charge_to_agency'
            );
        } else {
            \Modules\Wallet\Support\DollarPots::cut($payerKind, (int) $payerId, bcadd((string) $usd, '0', 2));
        }

        $data = [
            'charger_id' => $sender->id,
            'charger_type' => $chargeType,
            'user_id' => $receiver->id,
            'agency_id' => null,
            'user_type' => 'agency',
            'amount' => $this->wholeCoins($amount),
            'amount_type' => 2,
            'usd' => $usd,
            'is_used_transferred' => $transferred,
            'balance_before' => $before,
        ];

        $charge = $this->create($data);
        $this->writePrice($charge, $price);
        if ($price !== null) {
            $this->recordConversion($payerKind, (int) ($payerId ?? $sender->id), $charge, $usd, $this->wholeCoins($amount), $price, ConvertRates::AGENT);
        }
    }

    /** the one whole positive coin figure a write may carry: an int, or an integral float/digit string, never a fraction */
    private function wholeCoins(mixed $amount): int
    {
        if (is_int($amount) && $amount >= 1 && $amount <= self::MAX_AGENCY_TRANSFER) {
            return $amount;
        }
        if ((is_string($amount) || is_float($amount)) && is_numeric($amount) && (float) $amount >= 1 && (float) $amount <= self::MAX_AGENCY_TRANSFER && (float) $amount == floor((float) $amount)) {
            return (int) $amount;
        }

        throw new Exception(__('paymentgateways::api_responses.invalid_amount'));
    }

    public function chargeAgency($sender, \Illuminate\Database\Eloquent\Model $receiver, $chargeType, $amount, $usd = null, $transferred = false)
    {

        $amount = $this->wholeCoins($amount);
        $before = app(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction((int) $receiver->id, $amount);

        $usd ??= 0; // no price on a coin hand-over

        $data = [
            'charger_id' => $sender->id,
            'charger_type' => $chargeType,
            'user_id' => $receiver->id,
            'agency_id' => null,
            'user_type' => 'agency',
            'amount' => $amount,
            'amount_type' => 2,
            'usd' => $usd,
            'is_used_transferred' => $transferred,
            'balance_before' => $before,
            'action_user_id' => auth()->user()->id,

        ];

        $this->create($data);
    }

    public function userAgencySearch($request)
    {
        $type = $request->type;
        $id = $request->id;
        // an array id (id[]=x) is no id: it was cast to a string (Array to string conversion, 500)
        if (! is_scalar($id)) {
            $id = '';
        }

        if ($type === 'agency') {
            return [
                'agency' => GeneralAgencyResource::collection(
                    $this->shippingAgencyRepository->filterAgency($id)
                ),
                'user' => [],
            ];
        }

        if ($type === 'user') {
            return [
                'agency' => [],
                'user' => GeneralUserResource::collection(
                    $this->userRepository->filterUserNew($id)
                ),
            ];
        }

        return [
            'agency' => [],
            'user' => [],
        ];
    }


    /** most coins one agency transfer may move: the one ceiling every coin figure has (owner 2026-11-16: 9e15, exact in a JS number and in a float) */
    public const MAX_AGENCY_TRANSFER = 9_000_000_000_000_000;

    /** most dollars one transfer to a shipping agency may carry (the ceiling every panel charge uses) */
    public const MAX_USD_TO_AGENCY = 1000000;

    /**
     * What a transfer of dollars to a charge agency gives and costs, the one computation the transfer itself uses (agencyCoinsForUsd): the whole coins, and the dollars
     * the sender is really cut for them (cost_usd, two places, rounded UP to the cent of the coins, so it can be a cent above or below the dollars asked). A screen that quotes
     * a transfer shows cost_usd, not the figure typed. Nothing is written.
     *
     * @return array{coins: int, usd: string, cost_usd: string} usd = the dollars asked, as two places
     * @throws Exception a refusal in the user's words (an amount that is not valid, or no price set)
     */
    public function agencyQuote(mixed $usd): array
    {
        [$coins, $cost] = $this->agencyCoinsForUsd($usd);
        $plain = is_float($usd) ? sprintf('%.10F', $usd) : trim((string) $usd);

        return ['coins' => $coins, 'usd' => bcadd($plain, '0', 2), 'cost_usd' => $cost];
    }

    /**
     * Dollars in, whole coins out, and what those coins cost (#639). The request's figure became coins by `usd x rate` in
     * floating point and was written to a bigint column by MySQL's rounding, while the sender was cut from a decimal(12,2):
     * 0.004 dollars gave the agency 4 coins and cost 0.00, 0.0049 gave 5 and was logged as 4.90. Now the dollars are a plain
     * decimal cut to two places (at least 0.01), the coins are the exact decimal product cut toward zero (at least one), and
     * the sender pays what those coins are worth rounded UP to the cent - never less than they are.
     *
     * @return array{0: int, 1: string} coins, dollars to cut from the sender (two places)
     * @throws Exception a refusal in the user's words, before anything is read for writing
     */
    private function agencyCoinsForUsd(mixed $usd): array
    {
        $bad = fn () => new Exception(__('paymentgateways::api_responses.invalid_amount'));

        if ((! is_string($usd) && ! is_int($usd) && ! is_float($usd)) || (is_float($usd) && ! is_finite($usd))) {
            throw $bad();
        }
        $plain = is_float($usd) ? sprintf('%.10F', $usd) : trim((string) $usd);
        if (! preg_match('/\A\d{1,7}(\.\d+)?\z/', $plain)) {
            throw $bad();
        }
        $dollars = bcadd($plain, '0', 2);
        if (bccomp($dollars, '0.01', 2) < 0 || bccomp($dollars, (string) self::MAX_USD_TO_AGENCY, 2) > 0) {
            throw $bad();
        }

        // the one price: usd x N x the agency conversion percent; no percent set = no price (it used to fall back to 1 coin per dollar)
        $rate = \Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::AGENT);
        $priced = \Modules\Wallet\Support\ConvertRates::coinsForUsd($dollars, \Modules\Wallet\Support\ConvertRates::AGENT);
        if ($rate === null || $priced === null) {
            throw new Exception(__('paymentgateways::api_responses.service_unavailable'));
        }
        $coins = $priced['coins'];
        if ($coins < 1 || $coins > self::MAX_AGENCY_TRANSFER) {
            throw $bad();
        }

        // ceil to the cent of coins / rate
        $exact = bcdiv((string) $coins, bcadd(sprintf('%.6F', (float) $rate), '0', 6), 6);
        $cents = bcmul($exact, '100', 6);
        $up = bcadd($cents, '0', 0);
        if (bccomp($cents, $up, 6) > 0) {
            $up = bcadd($up, '1', 0);
        }

        return [$coins, bcdiv($up, '100', 2), $priced];
    }

    public function chargeAgencyToAnother(User $auth, $request)
    {
        // One whole number, judged before any lock and used everywhere below (the check, the debit, the credit, the ledger
        // row): `0.6` or `2.5` were cut to an int for the agency but added raw to the receiver, so the sender lost 0 or 2
        // coins and the receiver gained 1 or 3 (#620/#622 review).
        $rawAmount = $request->amount;
        if ((! is_string($rawAmount) && ! is_int($rawAmount)) || ! preg_match('/\A[1-9]\d{0,15}\z/', (string) $rawAmount)
            || (int) $rawAmount > self::MAX_AGENCY_TRANSFER) {
            throw new Exception(__('paymentgateways::api_responses.invalid_amount'));
        }
        $amountInt = (int) $rawAmount;

        // a strict string: a loose switch took JSON true for its first case
        $type = $request->input('type');
        if (! is_string($type) || ! in_array($type, ['user', 'agency'], true)) {
            throw new Exception(__('Unsupported transfer type. Choose either a user or an agency.'));
        }

        DB::beginTransaction();

        try {

            switch (true) {
                case $type === 'agency':
                    $authAgency = $this->shippingAgencyRepository->getAgencyByOwnerId($auth->id);
                    if (! $authAgency) {
                        throw new Exception(__('You do not own a shipping agency.'));
                    }
                    if ($authAgency->is_frozen) {
                        throw new Exception(__('paymentgateways::api_responses.frozenMassForYou'));
                    }
                    if (! $authAgency->status) {
                        throw new Exception(__('paymentgateways::api.notCharge'));
                    }

                    if ($authAgency->app_owner_id !== $auth->id) {
                        throw new Exception(__('paymentgateways::api.yorSelf'));
                    }
                    if ($authAgency->coins < $amountInt) {
                        throw new Exception(__('Your agency does not have enough coins for this transfer.'));
                    }

                    $this->handleAgencyCharge($authAgency, $request, $amountInt);
                    break;

                case $type === 'user':
                    $authAgency = $this->shippingAgencyRepository->getAgencyByOwnerId($auth->id);
                    if (! $authAgency) {
                        throw new Exception(__('You do not own a shipping agency.'));
                    }
                    if ($authAgency->is_frozen) {
                        throw new Exception(__('paymentgateways::api_responses.frozenMassForYou'));
                    }
                    // #1045 P2-1: a deactivated agency (status = 0) cannot pay a user, the same refusal the 'agency' door above gives.
                    if (! $authAgency->status) {
                        throw new Exception(__('paymentgateways::api.notCharge'));
                    }

                    $this->handleUserCharge($authAgency, $auth, $request, $amountInt);
                    break;

                default:
                    throw new Exception(__('Unsupported transfer type. Choose either a user or an agency.'));
            }

            DB::commit();

            return true;
        } catch (Exception $e) {
            DB::rollBack();
            // Rethrown as-is (#380, mirrors #144 above): findOrFail() in
            // handleAgencyCharge() throws a ModelNotFoundException whose default
            // message names the Eloquent model class - wrapping it in a bare
            // Exception used to erase that so the controller's generic catch
            // treated it (and any other internal exception here) as a safe,
            // user-facing message.
            throw $e;
        }
    }

    /** @param int|null $actionUserId the person who pressed (the "sent" history of the app reads it); null where the caller never said */
    public function agencyCharge($chargerId, $userId, $amount, $type, $usd, $chargeType, $transferred = false, $agencyId = null, ?int $actionUserId = null)
    {
        $usd ??= 0; // a coin transfer between people has no price

        $data = [
            'charger_id' => $chargerId,
            'charger_type' => $chargeType,
            'user_id' => $userId,
            'user_type' => $type,
            'amount' => $amount,
            'amount_type' => 2,
            'usd' => $usd,
            'is_used_transferred' => $transferred,
            'agency_id' => $agencyId,
        ];
        if ($actionUserId !== null) {
            $data['action_user_id'] = $actionUserId;
        }

        return $this->create($data);
    }

    private function handleAgencyCharge($authAgency, $request, int $amountInt)
    {

        // a transfer to itself moves no coins but would write a "sent" row, and the agents list is ranked by those rows
        if ((int) $authAgency->id === (int) $request->id) {
            throw new Exception(__('You cannot transfer coins to your own agency.'));
        }
        // #380: findOrFail() previously left this as a ModelNotFoundException,
        // whose default message names the Eloquent model class - not a safe,
        // user-facing string. find() + an explicit safe throw matches the
        // pattern the rest of this method already uses for "not found".
        // ShippingAgencyRepository has no plain find(); the model is used
        // directly here to avoid findById()'s extra eager-loaded relations.
        $chargeAgency = ShippingAgency::find($request->id);
        if (! $chargeAgency) {
            throw new Exception(__('The receiving agency was not found.'));
        }
        if (! $chargeAgency->status) {
            throw new Exception(__('The receiving agency is not active.'));
        }
        if ($chargeAgency->is_frozen) {
            throw new Exception(__('paymentgateways::api_responses.frozenMass'));
        }

        $this->processAgencyCharge($authAgency, $chargeAgency, $amountInt);
    }

    private function handleUserCharge($authAgency, $auth, $request, int $amountInt)
    {
        $receiver = self::isUserId($request->id) ? User::find((int) $request->id) : null;

        if (! $receiver) {
            throw new Exception(__('The receiving user was not found.'));
        }

        $this->processUserCharge($authAgency, $receiver, $amountInt, (int) $auth->id);
    }

    /**
     * @throws Exception
     */
    private function processAgencyCharge($authAgency, $chargeAgency, int $amount)
    {
        // LOW-6 fix (2026-08-31): lock both agency rows in a stable id order
        // (deadlock-free) and re-check the sender's coins UNDER THE LOCK before
        // debiting, instead of relying on the unsigned+strict column to reject a
        // concurrent double-spend with a raw DB out-of-range error.
        $lockIds = [$authAgency->id, $chargeAgency->id];
        sort($lockIds);
        ShippingAgency::whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get();

        $lockedAuth = ShippingAgency::where('id', $authAgency->id)->first();
        if ($lockedAuth->coins < $amount) {
            throw new Exception(__('balance not enough'));
        }

        // both rows are held (above, in id order); the move itself goes through the one engine that writes agencies.coins
        $engine = app(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class);
        $engine->adjustAgencyCoinsInTransaction((int) $authAgency->id, -(int) $amount);
        $engine->adjustAgencyCoinsInTransaction((int) $chargeAgency->id, (int) $amount);

        $this->agencyCharge(
            chargerId: $authAgency->id,
            userId: $chargeAgency->id,
            amount: $amount,
            type: 'agency',
            usd: 0,
            chargeType: 'agency',
            agencyId: null,
        );
    }

    /**
     * Coins of the agency to a person (its owner included): the one execution of both doors, charge-agency and the old charge_co_for_users.
     *
     * @return mixed the charge row
     *
     * @throws Exception
     */
    private function processUserCharge($authAgency, $receiver, int $amount, int $actionUserId)
    {
        // LOW-6 fix (2026-08-31): lock the sender agency row and re-check its
        // coins UNDER THE LOCK before debiting (agencies.coins), so concurrent
        // charges can't both pass the unlocked check and double-spend.
        $lockedAuth = ShippingAgency::where('id', $authAgency->id)->lockForUpdate()->first();
        if ($lockedAuth->coins < $amount) {
            throw new Exception(__('balance not enough'));
        }
        app(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class)->adjustAgencyCoinsInTransaction((int) $authAgency->id, -(int) $amount);
        try {
            CoinCredit::credit($receiver, $amount, UserCoinLogType::APP_CHARGE);
        } catch (BalanceCeilingExceeded) {
            // the receiver's balance is full: the caller rolls the whole transfer back (the agency's stock is not cut), the agent reads why
            throw new ReceiverBalanceFull(__('paymentgateways::api_responses.receiver_balance_full'));
        }

        $charge = $this->agencyCharge(
            chargerId: $authAgency->id,
            userId: $receiver->id,
            amount: $amount,
            type: 'user',
            usd: 0,
            chargeType: 'agency',
            agencyId: null,
            actionUserId: $actionUserId,
        );

        // #910: as in chargeTo - the side effects wait for the commit and cannot fail the transfer
        \App\Support\AfterCommit::guarded(function () use ($receiver, $amount) {
            app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $receiver->id, $amount ?? 0, 0, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_AGENCY_SALE);
        }, 'processUserCharge: charge side effects failed after a committed transfer', ['user_id' => $receiver->id, 'coins' => $amount]);
        ChargeTotal::add($receiver->id, $amount);

        return $charge;
    }
}
