<?php

namespace Modules\Wallet\Repositories\Eloquent;

use App\Domain\Repositories\AbstractRepository;
use Carbon\Carbon;


use Modules\Wallet\Entities\WalletLog;


class UserLogRepository extends AbstractRepository
{

    public function __construct()
    {
        parent::__construct(new WalletLog());
    }


    /**
     * A user's wallet history.
     *
     * Read from wallet_logs, the ledger every credit and payout is written to. Its `type`
     * column says which role earned the money (user, agency_owner), which is
     * what the caller filters on.
     */
    public function index($userId, $type = null, $startDate = null, $endDate = null, $page = 1, $perPage = 10)
    {
        $start = $startDate ? Carbon::parse($startDate)->startOfDay() : null;
        $end   = $endDate ? Carbon::parse($endDate)->endOfDay() : Carbon::now()->endOfDay();

        return $this->model
            ->where('user_id', $userId)
            ->when($type, function ($q) use ($type) {
                $q->where('type', $type);
            })
            ->when($start !== null && $end !== null, function ($q) use ($start, $end) {
                $q->whereBetween('created_at', [$start, $end]);
            })
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);
    }
}
