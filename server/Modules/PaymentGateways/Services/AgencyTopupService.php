<?php

namespace Modules\PaymentGateways\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;
use Modules\Wallet\Entities\Charge;

/**
 * A charging agency tops its balance up by a bank transfer (owner 2026-11-18): it picks a manual-transfer method and one of its packages, pays outside,
 * attaches the receipt and asks; the admin approves and the coins are added to agencies.coins, once, in the same transaction as the verdict. No coin ever
 * arrives by itself. The coins and the price are the ones the agent saw (kept on the request); the discount is the admin figure on the package, the price after
 * it is worked out.
 */
class AgencyTopupService
{
    public const TYPE = 'manual_transfer';
    public const PACKAGE_TYPE = 'shipping_agency';
    public const MAX_PENDING_SETTING = 'agency_topup_max_pending';
    public const DEFAULT_MAX_PENDING = 5;
    public const RECEIPT_FOLDER = 'agency-topup/';
    public const RECEIPT_MAX_BYTES = 5 * 1024 * 1024;

    /** the agency of this account: a live (not deleted), switched-on charging agency he owns */
    public function agencyOf(User $user): ShippingAgency
    {
        $agency = ShippingAgency::where('app_owner_id', $user->id)->where('type', 2)->where('status', 1)->first();
        if ($agency === null) {
            throw new AgencyRequestRefused('no_agency', 404);
        }

        return $agency;
    }

    /** @return list<array<string,mixed>> the transfer methods that are open (the automatic gateways of an agency are not offered here) */
    public function methods(): array
    {
        return PaymentCoin::where('package_type', self::PACKAGE_TYPE)->where('type', self::TYPE)->where('status', 1)->orderBy('id')->get()
            ->map(fn (PaymentCoin $g) => ['id' => (int) $g->id, 'title' => (string) $g->title, 'photo' => $g->photo, 'description' => (string) ($g->description ?? '')])
            ->all();
    }

    /** @return list<array<string,mixed>> the open packages of one open transfer method, with the price after the discount */
    public function products(int $gatewayId): array
    {
        $gateway = $this->openMethod($gatewayId);

        return Coin::open()->where('payment_gateway_id', $gateway->id)->orderBy('id')->get()
            ->map(fn (Coin $c) => $this->productRow($c))
            ->all();
    }

    private function productRow(Coin $c): array
    {
        return [
            'id' => (int) $c->id,
            'coins' => (string) $c->coin,
            'usd' => bcadd($c->usdExact(), '0', 2),
            'discount_percent' => $c->discount_percent === null ? null : (string) $c->discount_percent,
            'usd_due' => $c->usdDue(),
        ];
    }

    private function openMethod(int $gatewayId): PaymentCoin
    {
        $gateway = PaymentCoin::where('id', $gatewayId)->where('package_type', self::PACKAGE_TYPE)->where('type', self::TYPE)->where('status', 1)->first();
        if ($gateway === null) {
            throw new AgencyRequestRefused('method_unknown', 404);
        }

        return $gateway;
    }

    public static function maxPending(): int
    {
        $n = (int) (settings()->get(self::MAX_PENDING_SETTING) ?: self::DEFAULT_MAX_PENDING);

        return $n > 0 ? $n : self::DEFAULT_MAX_PENDING;
    }

    /** the receipt is a picture this server stored under the receipts folder: a free path is never taken */
    private function checkedReceipt(string $path): string
    {
        $path = ltrim($path, '/');
        $name = substr($path, strlen(self::RECEIPT_FOLDER));
        $folderOk = str_starts_with($path, self::RECEIPT_FOLDER) && $name !== '' && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/', $name) === 1 && ! str_contains($path, '..');
        if (! $folderOk) {
            throw new AgencyRequestRefused('receipt_invalid');
        }
        // the disk the signed upload wrote to (Common::webDisk: the default one when it serves a URL, else public), never a disk named here
        $disk = Storage::disk(\App\Helpers\Common::webDisk());
        if (! $disk->exists($path)) {
            throw new AgencyRequestRefused('receipt_invalid');
        }
        if ($disk->size($path) > self::RECEIPT_MAX_BYTES) {
            throw new AgencyRequestRefused('receipt_too_big');
        }
        if (! in_array(strtolower((string) pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new AgencyRequestRefused('receipt_invalid');
        }
        // the name is the sender's word, the first bytes are the file's own: a picture, not a script or a page with a picture's name
        if (! self::isPicture((string) $disk->get($path))) {
            throw new AgencyRequestRefused('receipt_invalid');
        }

        return $path;
    }

    /** PNG, JPEG or WEBP by their magic bytes */
    public static function isPicture(string $bytes): bool
    {
        return str_starts_with($bytes, "\x89PNG\r\n\x1a\n")
            || str_starts_with($bytes, "\xFF\xD8\xFF")
            || (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP');
    }

    /** where the admin opens the receipt: the URL of the disk it was stored on */
    public static function receiptUrl(string $path): string
    {
        return Storage::disk(\App\Helpers\Common::webDisk())->url($path);
    }

    public function request(User $user, int $coinId, string $receiptPath, ?string $idempotencyKey = null): AgencyTopupRequest
    {
        $key = $idempotencyKey !== null && $idempotencyKey !== '' ? substr($idempotencyKey, 0, 80) : null;
        if ($key !== null && ($again = AgencyTopupRequest::where('requester_id', $user->id)->where('idempotency_key', $key)->first())) {
            return $again;
        }

        $agency = $this->agencyOf($user);
        if ((int) $agency->is_frozen === 1) {
            throw new AgencyRequestRefused('frozen', 403);
        }
        $receipt = $this->checkedReceipt($receiptPath);

        $coin = Coin::open()->where('id', $coinId)->first();
        if ($coin === null) {
            throw new AgencyRequestRefused('product_unknown', 404);
        }
        $gateway = $this->openMethod((int) $coin->payment_gateway_id);

        return DB::transaction(function () use ($agency, $user, $gateway, $coin, $receipt, $key) {
            // the agency row is the lock of its own pending count: two taps at once cannot both pass the limit
            DB::table('agencies')->where('id', $agency->id)->lockForUpdate()->value('id');
            // the same key pressed twice at once: the first press has committed by the time the lock is ours, so the second one gets its row back (a duplicate reply), not a unique-key 500
            if ($key !== null && ($again = AgencyTopupRequest::where('requester_id', $user->id)->where('idempotency_key', $key)->first())) {
                return $again;
            }
            if (AgencyTopupRequest::where('agency_id', $agency->id)->where('status', AgencyTopupRequest::PENDING)->count() >= self::maxPending()) {
                throw new AgencyRequestRefused('too_many_pending', 429, ['max' => self::maxPending()]);
            }
            if (AgencyTopupRequest::where('receipt_path', $receipt)->exists()) {
                // one picture proves one transfer
                throw new AgencyRequestRefused('receipt_used', 409);
            }

            return AgencyTopupRequest::create([
                'agency_id' => $agency->id,
                'requester_id' => $user->id,
                'gateway_id' => $gateway->id,
                'coin_id' => $coin->id,
                'coins' => (int) $coin->coin,
                'usd' => bcadd($coin->usdExact(), '0', 4),
                'discount_percent' => $coin->discount_percent,
                'usd_due' => bcadd($coin->usdDue(), '0', 4),
                'receipt_path' => $receipt,
                'status' => AgencyTopupRequest::PENDING,
                'idempotency_key' => $key,
            ]);
        });
    }

    /** @return list<AgencyTopupRequest> the own requests of the agent, newest first */
    public function mine(User $user, int $limit = 30): array
    {
        $agency = $this->agencyOf($user);

        return AgencyTopupRequest::where('agency_id', $agency->id)->orderByDesc('id')->limit(max(1, min($limit, 100)))->get()->all();
    }

    /**
     * The verdict of the admin, once. The request row is locked and its status read under that lock, so a double press or two admins settle it once; the credit
     * is the engine's locked, bounded move of agencies.coins and its ledger row is written in the same transaction. Past the balance ceiling the request stays
     * pending and nothing is written.
     */
    public function decide(int $id, bool $approve, int $adminId, ?string $reason = null): AgencyTopupRequest
    {
        if (! $approve && ($reason === null || trim($reason) === '')) {
            throw new AgencyRequestRefused('reason_required');
        }

        return DB::transaction(function () use ($id, $approve, $adminId, $reason) {
            $row = AgencyTopupRequest::whereKey($id)->lockForUpdate()->first();
            if ($row === null) {
                throw new AgencyRequestRefused('request_unknown', 404);
            }
            // the move out of `pending` is ONE statement: only the press that finds the row still pending moves it, and only that press moves any coin. The lock above
            // queues two presses; this condition is what makes the second one a refusal even when its model was read before the first (a stale model)
            $moved = DB::table('f_payment_gateways__agency_topup_requests')->where('id', $row->id)->where('status', AgencyTopupRequest::PENDING)->update([
                'status' => $approve ? AgencyTopupRequest::APPROVED : AgencyTopupRequest::REJECTED,
                'reject_reason' => $approve ? null : mb_substr(trim((string) $reason), 0, 255),
                'decided_by' => $adminId,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);
            if ($moved !== 1) {
                throw new AgencyRequestRefused('already_decided', 409);
            }

            if ($approve) {
                $engine = app(ShippingAgencyCoinsEngine::class);
                $locked = DB::table('agencies')->where('id', $row->agency_id)->where('type', 2)->whereNull('deleted_at')->lockForUpdate()->first(['coins', 'is_frozen']);
                if ($locked === null) {
                    throw new AgencyRequestRefused('no_agency', 404);
                }
                if ((int) $locked->is_frozen === 1) {
                    throw new AgencyRequestRefused('frozen', 403);
                }
                if ((int) $locked->coins + (int) $row->coins > ShippingAgencyCoinsEngine::OWNER_TOP_UP_MAX_COINS) {
                    throw new AgencyRequestRefused('balance_full', 422);
                }

                $before = $engine->adjustAgencyCoinsInTransaction((int) $row->agency_id, (int) $row->coins);

                $charge = new Charge();
                $charge->charger_id = $adminId;
                $charge->charger_type = 'dash';
                $charge->user_id = $row->agency_id;
                $charge->agency_id = $row->agency_id;
                $charge->user_type = 'agency';
                $charge->amount = $row->coins;
                $charge->usd = $row->usd_due;
                $charge->balance_before = $before;
                $charge->balance_after = $before + (int) $row->coins;
                $charge->admin_note = 'topup #' . $row->id;
                $charge->save();

                DB::table('f_payment_gateways__agency_topup_requests')->where('id', $row->id)->update(['ledger_charge_id' => $charge->id]);
            }

            $row = $row->fresh();
            \Modules\PaymentGateways\Support\AgencyRequestNotice::send((int) $row->requester_id, 'topup', $approve, (int) $row->coins, $row->reject_reason);

            return $row;
        });
    }
}
