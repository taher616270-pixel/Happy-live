<?php

namespace Modules\Wallet\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Exception;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\WalletLog;
use Modules\Wallet\Entities\WalletTemplate;
use Modules\Wallet\Repositories\Eloquent\UserLogRepository;
use Modules\Wallet\Repositories\WalletRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use App\Helpers\Common;

class WalletService
{
    protected $walletRepo;

    public function __construct(WalletRepositoryInterface $walletRepo ,private readonly UserLogRepository $userCoinLogRepository)
    {
        $this->walletRepo = $walletRepo;
    }
 
    public function transfer(int $fromUserId, int $toUserId, float $amount)
    {
        try {
            // The columns are decimal(12,2): compare and write the same rounded figure.
            $amount = round($amount, 2);
            if ($amount <= 0) {
                throw new \Modules\Wallet\Exceptions\NotInfMoneyException('Invalid amount.');
            }

            if ($fromUserId === $toUserId) {
                throw new \Modules\Wallet\Exceptions\NotInfMoneyException('Cannot transfer to the same wallet.');
            }

            return DB::transaction(function () use ($fromUserId, $toUserId, $amount) {
                // Ensure both wallet rows exist before locking.
                $this->walletRepo->getWalletByUserId($fromUserId)
                    ?? $this->walletRepo->createWallet(['user_id' => $fromUserId, 'balance' => 0]);
                $this->walletRepo->getWalletByUserId($toUserId)
                    ?? $this->walletRepo->createWallet(['user_id' => $toUserId, 'balance' => 0]);

                // Lock both wallet rows in a consistent order (by user_id ascending) to avoid deadlock.
                $lockIds = [$fromUserId, $toUserId];
                sort($lockIds);
                $locked = UserWallet::whereIn('user_id', $lockIds)->orderBy('user_id')->lockForUpdate()->get()->keyBy('user_id');

                // Read the balances from the rows the lock returned. A second
                // plain SELECT would come from the transaction's snapshot
                // (taken by the existence checks above) and see a stale
                // balance that a concurrent transfer has already spent.
                $fromWallet = $locked->get($fromUserId);
                $toWallet = $locked->get($toUserId);

                $available = wallet_available_by_wallet($fromWallet);
                if ($available < $amount) {
                    throw new \Modules\Wallet\Exceptions\NotInfMoneyException('Insufficient balance.');
                }

                $fromBefore = $fromWallet->balance - $fromWallet->cut_amount - $fromWallet->pending_amount;
                $toBefore = $toWallet->balance - $toWallet->cut_amount - $toWallet->pending_amount;

                $this->walletRepo->updateWallet($fromWallet->id, ['cut_amount' => $fromWallet->cut_amount + $amount]);

                $this->walletRepo->createLog([
                    'wallet_id' => $fromWallet->id,
                    'user_id' => $fromUserId,
                    'amount' => -$amount,
                    'operation' => 'transfer',
                    'type' => 'transfer',
                    'before_amount' => $fromBefore,
                    'after_amount' => $fromBefore - $amount,
                    'related_id'  =>  $toUserId,
                    // Stamp what the pointer points at. `related_id` alone is
                    // just an integer, and users/agencies share id values.
                    'related_type' => WalletLog::RELATED_USER,

                ]);

                $this->walletRepo->updateWallet($toWallet->id, ['balance' => $toWallet->balance + $amount]);
                $this->walletRepo->createLog([
                    'wallet_id' => $toWallet->id,
                    'user_id' => $toUserId,
                    'amount' => $amount,
                    'operation' => 'transfer',
                    'type' => 'transfer',
                    'before_amount' => $toBefore,
                    'after_amount' => $toBefore + $amount,
                    'related_id'  =>  $fromUserId,
                    'related_type' => WalletLog::RELATED_USER,
                ]);

                return ['status' => 'success'];
            });
        } catch (\Modules\Wallet\Exceptions\NotInfMoneyException $e) {
            // Deliberate, safe, user-facing refusal - UsersWalletController's
            // handleRequest() also carves this class out when transfer() is
            // called through it directly.
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Exception $e) {
            // anything else here (a QueryException from the wallet repo, a lock timeout, ...) is logged, never forwarded
            // as raw exception text through this array's 'message' key.
            \Log::error('WalletService::transfer failed', [
                'from_user_id' => $fromUserId,
                'to_user_id' => $toUserId,
                'error' => $e->getMessage(),
            ]);

            return ['status' => 'error', 'message' => __('api_responses.something_went_wrong')];
        }
    }

    public function getWalletTransactions($request)
    {
        $userId = Auth::user()->id ;
        $type = $request['type'] ?? 'add';
        $perPage = $request['per_page'] ?? 15;
        $page = $request['page'] ?? 1;  
        return $this->walletRepo->getTransactions($userId,$type  ,$perPage , $page);

    }

    public function getTemplate($type): Collection|array
    {
        return WalletTemplate::with('fields')->where('type', $type)->get();
    }


       public function history($userId, $type,$startDate, $endDate, $page, $perPage)
    {
        return $this->userCoinLogRepository->index($userId, $type, $startDate, $endDate,$page, $perPage);
    }



    public function getProfitsByType($params)
    {
        $userId = Auth::user()->id;
        $type = $params['type'] ?? 'user';
        return $this->walletRepo->getProfitsByType($userId,$type);
    }

    public function getLatestTransactions($params)
    {
        $userId = Auth::user()->id;
        $limit = $params['limit'] ?? 20;

        return $this->walletRepo->getLatestTransactions($userId, $limit);
    }
    
}
