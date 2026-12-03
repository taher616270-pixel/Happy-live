<?php
namespace Modules\Wallet\Http\Controllers\Api;

use App\Helpers\Common;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Modules\Wallet\Http\Requests\MakeTransferRequest;
use Modules\Wallet\Http\Resources\ProfitTypeResource;
use Modules\Wallet\Http\Resources\TransactionLogsResource;
use Modules\Wallet\Http\Resources\UserCoinLogItemResource as UserCoinLogResource;
use Modules\Wallet\Services\WalletService;
use Modules\Wallet\Transformers\WalletTemplateResource;

class WalletController extends Controller
{
    public function __construct(private readonly WalletService $walletService )
    {
    }

       public function history(Request $request)
    {
        $user = $request->user();
        $data = $this->walletService->history($user->id, $request->type, $request->start_date, $request->end_date, $request->page, $request->per_page);

        return Common::apiResponse(true, '', UserCoinLogResource::collection($data), 200);
    }

    public function getWalletTransactions(Request $request)
    {
        $result = $this->walletService->getWalletTransactions($request->all());
        return Common::apiResponse(1, 'success', TransactionLogsResource::collection( $result), 201);
    }

    public function getTemplate(Request $request): JsonResponse|AnonymousResourceCollection
    {
        $type = $request->query('type');

        if (!$type) {
            return response()->json([
                'message' => 'The "type" parameter is required.',
            ], 422);
        }

        $result = $this->walletService->getTemplate($type);

        return Common::apiResponse(1, 'success', WalletTemplateResource::collection( $result));
    }


   public function getProfitsByType(Request $request)
    {
        $data = $this->walletService->getProfitsByType($request->all());

        return Common::apiResponse(
            1,
            'success',
            ProfitTypeResource::collection($data)
        );
    }

    public function getLatestOperations(Request $request)
    {
        $data = $this->walletService->getLatestTransactions($request->all());

        return Common::apiResponse(
            1,
            'success',
            TransactionLogsResource::collection($data)
        );
    }


}

