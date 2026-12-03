<?php

namespace Modules\PaymentGateways\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\AgencyWithdrawMethod;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;
use Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException;
use Modules\PaymentGateways\Exceptions\ShippingAgencyFrozenException;
use Modules\PaymentGateways\Exceptions\ShippingAgencyHoldShortException;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Enum\UserTypeEnum;
use Modules\Wallet\Exceptions\NotInfMoneyException;

/**
 * A charging agency takes coins out of its balance (owner 2026-11-11, 2026-11-18: inside the charging agency, not through the withdrawal add-on). The agent
 * asks in coins; the dollars come from the one coin price N of the wallet (coins / N, no conversion fee), less the commission of the method the admin set. The coins are
 * HELD in agencies.pending_coins by ShippingAgencyCoinsEngine, the one writer of the agency balance, and the admin settles the hold once: approved (paid outside)
 * takes it for good, rejected gives it back.
 */
class AgencyWithdrawService
{
    public function __construct(private readonly AgencyTopupService $agencies, private readonly ShippingAgencyCoinsEngine $engine)
    {
    }

    /** @return array{available: string, held: string, balance: string, rate: string} the coins that can still be asked for, those held for open requests, the coins the agency has (what a transfer can spend), and N */
    public function overview(User $user): array
    {
        $agency = $this->agencies->agencyOf($user);
        $row = DB::table('agencies')->where('id', $agency->id)->first(['coins', 'pending_coins']);

        return [
            'available' => (string) $this->engine->withdrawableCoins((int) $agency->id),
            'held' => (string) (int) ($row->pending_coins ?? 0),
            'balance' => (string) (int) ($row->coins ?? 0),
            'rate' => $this->rate(),
        ];
    }

    /** the one coin price: coins in one dollar. Not set: nothing is priced (never a default). */
    private function rate(): string
    {
        $n = (string) app(\App\Contracts\CoinRate::class)->current();
        if (preg_match('/\A[1-9][0-9]{0,17}\z/', $n) !== 1) {
            throw new AgencyRequestRefused('no_rate');
        }

        return $n;
    }

    /** @return list<array<string,mixed>> */
    public function methods(): array
    {
        return AgencyWithdrawMethod::with('fields')->where('status', 1)->orderBy('sort')->orderBy('id')->get()
            ->map(fn (AgencyWithdrawMethod $m) => [
                'id' => (int) $m->id,
                'name' => (string) $m->name,
                'image' => $m->image,
                'fee_percent' => (string) $m->fee_percent,
                'min_amount' => bcadd((string) $m->min_amount, '0', 2),
                'max_amount' => $m->max_amount === null ? null : bcadd((string) $m->max_amount, '0', 2),
                'min_coins' => $this->coinsOf((string) $m->min_amount, true),
                'max_coins' => $m->max_amount === null ? null : $this->coinsOf((string) $m->max_amount, false),
                'instructions' => (string) ($m->instructions ?? ''),
                'fields' => $m->fields->map(fn ($f) => ['id' => (int) $f->id, 'name' => (string) $f->name, 'type' => (string) $f->type, 'required' => (bool) $f->required])->all(),
            ])->all();
    }

    /** the coins a dollar limit is worth at the coin price N (the minimum rounds up, the maximum down), null when N is not set */
    private function coinsOf(string $usd, bool $up): ?string
    {
        try {
            $n = $this->rate();
        } catch (AgencyRequestRefused) {
            return null;
        }
        $exact = bcmul($usd, $n, 4);
        $whole = bcadd($exact, '0', 0);

        return $up && bccomp($exact, $whole, 4) > 0 ? bcadd($whole, '1', 0) : $whole;
    }

    private function method(int $id): AgencyWithdrawMethod
    {
        $m = AgencyWithdrawMethod::with('fields')->where('id', $id)->where('status', 1)->first();
        if ($m === null) {
            throw new AgencyRequestRefused('method_unknown', 404);
        }

        return $m;
    }

    /** @return array{coins: int, rate: string, usd: string, fee_percent: string, fee: string, net: string} */
    public function quote(User $user, mixed $coins, int $methodId): array
    {
        $this->agencies->agencyOf($user);

        return $this->priced($this->wholeCoins($coins), $this->method($methodId));
    }

    private function wholeCoins(mixed $coins): int
    {
        if ((! is_int($coins) && ! is_string($coins)) || preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $coins) !== 1 || (int) $coins > ShippingAgencyCoinsEngine::OWNER_TOP_UP_MAX_COINS) {
            throw new AgencyRequestRefused('bad_amount');
        }

        return (int) $coins;
    }

    private function priced(int $coins, AgencyWithdrawMethod $method): array
    {
        $rate = $this->rate();
        $usd = bcdiv((string) $coins, $rate, 4);
        $feePercent = (string) $method->fee_percent;
        $fee = bcdiv(bcmul($usd, $feePercent, 6), '100', 4);
        $net = bcsub($usd, $fee, 4);

        if (bccomp($usd, (string) $method->min_amount, 4) < 0) {
            throw new AgencyRequestRefused('below_min', 422, ['amount' => bcadd((string) $method->min_amount, '0', 2)]);
        }
        if ($method->max_amount !== null && bccomp($usd, (string) $method->max_amount, 4) > 0) {
            throw new AgencyRequestRefused('above_max', 422, ['amount' => bcadd((string) $method->max_amount, '0', 2)]);
        }
        if (bccomp($net, '0.01', 4) < 0) {
            throw new AgencyRequestRefused('too_small');
        }

        return ['coins' => $coins, 'rate' => $rate, 'usd' => $usd, 'fee_percent' => $feePercent, 'fee' => $fee, 'net' => $net];
    }

    /** @param  array<int|string,mixed>  $fields  field id => the value typed */
    public function request(User $user, mixed $coins, int $methodId, array $fields, ?string $expectedNet = null, ?string $idempotencyKey = null): AgencyWithdrawRequest
    {
        $key = $idempotencyKey !== null && $idempotencyKey !== '' ? substr($idempotencyKey, 0, 80) : null;
        if ($key !== null && ($again = AgencyWithdrawRequest::where('requester_id', $user->id)->where('idempotency_key', $key)->first())) {
            return $again;
        }

        $agency = $this->agencies->agencyOf($user);
        $method = $this->method($methodId);
        $quote = $this->priced($this->wholeCoins($coins), $method);
        // what the agent confirmed is what is asked: the price or the commission changed after his quote means a new quote
        if ($expectedNet !== null && bccomp(bcadd($expectedNet, '0', 2), bcadd($quote['net'], '0', 2), 2) !== 0) {
            throw new AgencyRequestRefused('quote_changed', 409);
        }
        $stored = $this->fieldsOf($method, $fields);

        try {
            return DB::transaction(function () use ($agency, $user, $method, $quote, $stored, $key) {
                // the hold locks the agency row first, so the pending count below is read under the same lock
                $this->engine->holdForWithdrawalInTransaction((int) $agency->id, $quote['coins']);
                if (AgencyWithdrawRequest::where('agency_id', $agency->id)->where('status', AgencyWithdrawRequest::PENDING)->count() >= AgencyTopupService::maxPending()) {
                    throw new AgencyRequestRefused('too_many_pending', 429, ['max' => AgencyTopupService::maxPending()]);
                }

                return AgencyWithdrawRequest::create([
                    'agency_id' => $agency->id,
                    'requester_id' => $user->id,
                    'method_id' => $method->id,
                    'method_name' => (string) $method->name,
                    'coins' => $quote['coins'],
                    'rate' => $quote['rate'],
                    'usd' => $quote['usd'],
                    'fee_percent' => $quote['fee_percent'],
                    'fee' => $quote['fee'],
                    'net' => $quote['net'],
                    'fields' => $stored,
                    'status' => AgencyWithdrawRequest::PENDING,
                    'idempotency_key' => $key,
                ]);
            });
        } catch (CoinsRowNotFoundException) {
            throw new AgencyRequestRefused('no_agency', 404);
        } catch (ShippingAgencyFrozenException) {
            throw new AgencyRequestRefused('frozen', 403);
        } catch (NotInfMoneyException) {
            throw new AgencyRequestRefused('not_enough', 422);
        }
    }

    /** @return array<string,string> the typed value of each field of the method, by the field name; a missing required one refuses */
    private function fieldsOf(AgencyWithdrawMethod $method, array $typed): array
    {
        $out = [];
        foreach ($method->fields as $field) {
            $value = $typed[$field->id] ?? $typed[(string) $field->id] ?? null;
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value === '') {
                if ($field->required) {
                    throw new AgencyRequestRefused('field_required', 422, ['field' => $field->name]);
                }
                continue;
            }
            if (mb_strlen($value) > 255 || ($field->type === 'number' && preg_match('/\A[0-9 +\-]{1,40}\z/', $value) !== 1)) {
                throw new AgencyRequestRefused('field_invalid', 422, ['field' => $field->name]);
            }
            $out[(string) $field->name] = $value;
        }

        return $out;
    }

    /** @return list<AgencyWithdrawRequest> the own requests of the agent, newest first */
    public function mine(User $user, int $limit = 30): array
    {
        $agency = $this->agencies->agencyOf($user);

        return AgencyWithdrawRequest::where('agency_id', $agency->id)->orderByDesc('id')->limit(max(1, min($limit, 100)))->get()->all();
    }

    /**
     * The verdict of the admin, once, under the lock of the request: approved takes the held coins for good (the money is paid outside), rejected gives
     * the hold back. A refusal always succeeds. An approval whose hold or coins are gone is refused and the request stays pending for the admin to reject.
     */
    public function decide(int $id, bool $approve, int $adminId, ?string $reason = null): AgencyWithdrawRequest
    {
        if (! $approve && ($reason === null || trim($reason) === '')) {
            throw new AgencyRequestRefused('reason_required');
        }

        return DB::transaction(function () use ($id, $approve, $adminId, $reason) {
            $row = AgencyWithdrawRequest::whereKey($id)->lockForUpdate()->first();
            if ($row === null) {
                throw new AgencyRequestRefused('request_unknown', 404);
            }
            // the move out of `pending` is ONE statement: only the press that finds the row still pending moves it, and only that press takes or gives back the hold
            $moved = DB::table('f_payment_gateways__agency_withdraw_requests')->where('id', $row->id)->where('status', AgencyWithdrawRequest::PENDING)->update([
                'status' => $approve ? AgencyWithdrawRequest::APPROVED : AgencyWithdrawRequest::REJECTED,
                'reject_reason' => $approve ? null : mb_substr(trim((string) $reason), 0, 255),
                'decided_by' => $adminId,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);
            if ($moved !== 1) {
                throw new AgencyRequestRefused('already_decided', 409);
            }

            if ($approve) {
                try {
                    $before = (int) DB::table('agencies')->where('id', $row->agency_id)->where('type', 2)->lockForUpdate()->value('coins');
                    $this->engine->takeWithdrawalHoldInTransaction((int) $row->agency_id, (int) $row->coins);
                } catch (CoinsRowNotFoundException) {
                    throw new AgencyRequestRefused('no_agency', 422);
                } catch (ShippingAgencyHoldShortException) {
                    throw new AgencyRequestRefused('pot_short', 422);
                }

                $charge = new Charge();
                $charge->charger_id = $adminId;
                $charge->charger_type = 'dash';
                $charge->user_id = $row->agency_id;
                $charge->agency_id = null;
                $charge->user_type = UserTypeEnum::AGENCY;
                $charge->amount = -1 * (int) $row->coins;
                $charge->amount_type = Charge::ENTITY_LEDGER;
                $charge->usd = 0;
                $charge->balance_before = $before;
                $charge->balance_after = $before - (int) $row->coins;
                $charge->admin_note = 'withdraw #' . $row->id;
                $charge->save();
            } else {
                $this->engine->releaseWithdrawalHoldInTransaction((int) $row->agency_id, (int) $row->coins);
            }

            $row = $row->fresh();
            \Modules\PaymentGateways\Support\AgencyRequestNotice::send((int) $row->requester_id, 'withdraw', $approve, (int) $row->coins, $row->reject_reason);

            return $row;
        });
    }
}
