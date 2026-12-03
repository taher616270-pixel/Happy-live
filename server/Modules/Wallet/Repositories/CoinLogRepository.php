<?php

namespace Modules\Wallet\Repositories;



use App\Domain\Repositories\AbstractRepository;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class CoinLogRepository extends AbstractRepository
{


    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new CoinLog());

    }

    public function getCoinsByUserId($userId, string $searchKey = null)
    {
        return $this->model::where('user_id', $userId)
            ->when($searchKey, fn($q) => $q->where('trx', 'like', $searchKey))
            ->orderByDesc('id')->get();
    }


    public function getCoinsById($id)
    {
        return $this->model::find($id);
            
    }

    public function getUserCoinLogs()
    {
        // user_type was migrated to FQCN (2025_09_09_104001); the short value is
        // kept only as a fallback for rows written before that migration ran.
        return CoinLog::query()
            ->whereIn('user_type', [User::class, 'user'])
            ->where('user_id', Auth::id())
            ->latest()
            ->get();
    }

    public function getShippingAgencyCoinLogs($id)
    {
        return CoinLog::query()
            ->whereIn('user_type', [ShippingAgency::class, 'shipping_agency'])
            ->where('user_id',$id )
            ->latest()
            ->get();
    }
}
