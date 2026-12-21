<?php

namespace Modules\GamesUtd\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Services\Wave\WaveFlowResult;
use Modules\GamesUtd\Services\Wave\WaveWallet;

/**
 * The second studio's two calls (GET userInfo, POST submitFlow), in the provider's own shape: {success, message,
 * data{id, balance, name, profilePicture}}. VerifyWaveToken checks the token first and WaveWallet decides about the
 * coins; this class only turns the answer into a status: 200 for a success (a held win is one), 422 for a refusal,
 * 429 for too many calls.
 */
class WaveGameController extends Controller
{
    public function __construct(private readonly WaveWallet $wallet)
    {
    }

    public function userInfo(Request $request): JsonResponse
    {
        try {
            $session = $request->attributes->get('wave_session');
            $user = User::withoutProfileAppends()->find($session->userId);
            if ($user === null) {
                return $this->fail(404, 'User not found');
            }

            return $this->ok($user, (int) $user->coin_balance, 'User info fetched successfully');
        } catch (\Throwable $e) {
            Log::error('wave userInfo failed', \App\Support\FailureForLog::of($e));

            return $this->fail(500, 'Server error');
        }
    }

    public function submitFlow(Request $request): JsonResponse
    {
        try {
            $session = $request->attributes->get('wave_session');
            $body = $request->json()->all() ?: $request->all();
            if ($body === []) {
                return $this->fail(422, 'Invalid request body.');
            }

            $result = $this->wallet->submit($session, $body['betAmount'] ?? null, $body['type'] ?? null, $request->ip());

            if (! $result->ok) {
                return match ($result->reason) {
                    WaveFlowResult::RATE_LIMITED => $this->fail(429, 'Too many requests.'),
                    WaveFlowResult::INSUFFICIENT => $this->fail(422, 'Insufficient balance'),
                    WaveFlowResult::USER_MISSING => $this->fail(422, 'User not found'),
                    WaveFlowResult::INVALID_TYPE, WaveFlowResult::INVALID_AMOUNT => $this->fail(422, 'Invalid request body.'),
                    default => $this->fail(422, 'Request refused.'),
                };
            }

            $user = User::withoutProfileAppends()->find($session->userId);
            if ($user === null) {
                return $this->fail(422, 'User not found');
            }

            return $this->ok($user, $result->balance, 'success');
        } catch (\Throwable $e) {
            Log::error('wave submitFlow failed', \App\Support\FailureForLog::of($e));

            return $this->fail(500, 'Server error');
        }
    }

    private function ok(User $user, int $balance, string $message): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => [
            'id' => $user->id,
            'balance' => $balance,
            'name' => $user->name,
            'profilePicture' => getImagePath(\App\Support\Avatar::of($user)),
        ]]);
    }

    private function fail(int $status, string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
