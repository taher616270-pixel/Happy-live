<?php

namespace Modules\PaymentGateways\Contracts;

/**
 * A party of the shipping coin chain as the wallet engine sees it (ShippingAgencyCoinsEngine): the row whose balance it locks and moves,
 * and the country its ledger legs are filed under. The engine names no shipping model (ShippingAgencyWallet is the party today).
 */
interface ShippingWalletParty
{
    public function walletId(): int;

    public function walletCountryId(): ?int;
}
