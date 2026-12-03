<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

/**
 * The manual transfer of a charging agency (owner 2026-11-18): a row the admin writes with the transfer details; the agent pays outside and the admin approves
 * the request. It starts no purchase (begin() answers nothing, so buyCoins refuses it) and no coin ever arrives from it by itself.
 */
final class ManualTransferDriver extends GatewayDriver
{
    public function type(): string
    {
        return 'manual_transfer';
    }

    public function addon(): string
    {
        return 'payment_gateways';
    }
}
