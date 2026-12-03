<?php

namespace Modules\Wallet\Http\Controllers\Api;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\Controller;
use Modules\Wallet\Support\UserCoinReportSources;
use Modules\Wallet\Http\Resources\RecevingReportResource;
use Modules\Wallet\Http\Resources\TrxResource;
use Modules\Wallet\Repositories\CoinLogRepository;
use Modules\Wallet\Http\Resources\RechargeCoinsReportResource;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Entities\CoinLog;

class CoinReportController extends Controller
{
    public function index()
    {
        $type = request('type', 'givin');

        // `?: 'user'`, not request()'s own default: the app sends `class=` with
        // nothing after it on every caller but the agency shipping screen, and
        // a key that is present holds '' rather than falling back. '' matched
        // neither arm below, so the else returned [] - and the live diamond
        // record screen showed "no transactions" to every user on every client.
        $class = request('class') ?: 'user';

        if ($class === 'user') {
            $data = match ($type) {
                'givin'    => $this->givinCoins(),
                'receving' => $this->receivingCoins(),
                'recharge' => $this->rechargeCoins(),
                default    => [],
            };
        } elseif ($class === 'shipping') {
            $data = $this->rechargeShippingCoins();
        } else {
            $data = [];
        }

        return Common::apiResponse(1, '', $data, 200);
    }

    /** the diamonds' exchange report: the agencies feature answers (a server without it has no exchange to report) */
    public function givinCoins()
    {
        return \App\Support\FeatureCalls::call('diamonds.exchange_report', [], auth()->user()->id, request('start_date'), request('end_date'));
    }

    public function receivingCoins()
    {
        $user = auth()->user();
        $data = Charge::where("user_id", $user->id)
        ->when(request("start_date") && request("end_date"), function ($q) {
            $q->whereDate("created_at", ">=", request("start_date"))
              ->whereDate("created_at", "<=", request("end_date"));
        })
        ->with(\Modules\Wallet\Services\Charges\ChargePartyPresenter::chargerRelationsQuery())
        ->orderBy("created_at", "desc")

        ->paginate(10);

        return RecevingReportResource::collection($data);
    }


    public function rechargeCoins()
    {
        $user = auth()->user();
        $paymentCoins = $this->purchaseMethods();
        if ($this->noPurchaseReport($paymentCoins)) {
            return [];
        }
        $data = CoinLog::where("user_id", $user->id)
            ->where('status', 1)
            ->where('user_type', User::class)
            ->whereIn('method', $paymentCoins)
            ->when(request("start_date") && request("end_date"), function ($q) {
                $q->whereDate("created_at", ">=", request("start_date"))
                    ->whereDate("created_at", "<=", request("end_date"));
            })
            ->orderBy("created_at", "desc")
            ->paginate(10);//->get();
        return RechargeCoinsReportResource::collection($data);
    }
    public function rechargeShippingCoins()
    {
        $shippingAgency = auth()->user()->shippingAgency;
        if (!$shippingAgency) {
            return  [];
        }
        
        $paymentCoins = $this->purchaseMethods();
        if ($this->noPurchaseReport($paymentCoins)) {
            return [];
        }
        $data = CoinLog::where("user_id", $shippingAgency->id)
            ->where('status', 1)
            ->where('user_type', $shippingAgency->getMorphClass())
            ->whereIn('method', $paymentCoins)
            ->when(request("start_date") && request("end_date"), function ($q) {
                $q->whereDate("created_at", ">=", request("start_date"))
                    ->whereDate("created_at", "<=", request("end_date"));
            })
            ->orderBy("created_at", "desc")
            ->paginate(10);
        return RechargeCoinsReportResource::collection($data);
    }



    private function noPurchaseReport(array $paymentCoins): bool
    {
        return $paymentCoins === [] || ! Schema::hasTable('coin_logs');
    }

    /** the gateway types that sell coins, asked of the payment gateways; a server without them has none, so the report is empty */
    private function purchaseMethods(): array
    {
        $answer = \App\Support\FeatureCalls::call('payments.coin_package_types', ['types' => [], 'titles' => []]);

        return $answer['types'] ?? [];
    }

    public function eventCoins()
    {
        // a date is a string: `start_date[]=x` is an array, and the report asks for "no window" rather than failing on it
        $start = request('start_date');
        $end = request('end_date');
        $start = is_string($start) ? $start : null;
        $end = is_string($end) ? $end : null;
        // the rows the features registered (the daily prize's) come first, the events' own after: the order the report always had
        $result = array_merge(
            UserCoinReportSources::rows(auth()->user()->id, $start, $end),
            \App\Support\FeatureCalls::call('event_reports.user_coin_report', [], auth()->user()->id, $start, $end)
        );

        return Common::apiResponse(1, '', $result, 200);
    }

    /** the user's purchase transactions (GET trxs) */
    public function trxLog(Request $request)
    {
        $user = $request->user();
        $searchKey = $request->search_key ?? null;
        $trx = app(CoinLogRepository::class)->getCoinsByUserId($user->id, $searchKey);
        return Common::apiResponse(1, '', TrxResource::collection($trx), 200);
    }


}
