<?php

namespace Modules\Wallet\Support;

/**
 * THE ONE shape every spend endpoint answers with on a refused balance
 * The same status, the same message wording, and the
 * `required`/`available` fields a client needs to show a shortfall
 * without a second round trip - none of which the plain apiResponse(0,
 * $message, null, $status) calls scattered per-endpoint ever carried.
 *
 * 407 by default: the status every balance-specific refusal already used
 * before this (Mall, gifts, ...) and the one existing app
 * builds already map to a dedicated "low balance" display path
 * (NetworkExceptions.LowBalance) - not a new contract, just the one this
 * platform already had made consistent.
 */
final class InsufficientBalance
{
    public static function response(?int $required, ?int $available, ?string $message = null, int $statusCode = 407)
    {
        return response()->json([
            'success'   => false,
            'message'   => $message !== null && $message !== '' ? __($message) : __('wallet::api_responses.insufficient_balance'),
            'data'      => null,
            'required'  => $required,
            'available' => $available,
            'paginates' => null,
        ], $statusCode);
    }
}
