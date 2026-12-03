<?php

namespace Modules\PaymentGateways\Services;

use Modules\Wallet\Repositories\ChargeRepository;

/**
 * The user's charge history (received / sent, by date, by sender). It was a method of the charging service; the history screens are this
 * feature's and the charge agency (its add-on) asks it for the same list.
 */
class ChargeHistory
{
    public function __construct(private readonly ChargeRepository $chargeRepository) {}

    public function getChargeUserHistory($userId, $type, $by_date = null, $chargeType = null, $searchKey = null)
    {
        // the rows of one person: received or sent, nothing else. Any other type (none, text, an array) used to skip the person filter and list every user's charges
        if (! in_array($type, ['received', 'sent'], true)) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        $charge = $this->chargeRepository->getChargeHistory($chargeType);
        if ($type === 'received') {
            $charge = $charge/* ->where('user_type', $charger_type) */->where('user_id', $userId);
        }
        if ($type === 'sent') {
            $charge = $charge/* ->where('charger_type', $charger_type) */->where('action_user_id', $userId);
        }

        // a query-string array (by_date[]=x) is no date: read as absent, never as a string
        if (! is_string($by_date)) {
            $by_date = null;
        }

        if ($searchKey !== null) {
            $charge = $charge->when($searchKey, fn($query) => $query->whereHas('sender', fn($q) => $q->searchByUid($searchKey)));
        }
        if ($by_date) {
            $charge = $charge->where('created_at', 'like', "%$by_date%");
        }

        return $charge->orderByDesc('created_at')->get();
    }

}
