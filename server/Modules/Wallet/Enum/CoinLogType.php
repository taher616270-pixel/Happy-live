<?php

namespace Modules\Wallet\Enum;

/**
 * What the ledger needs to know of the type of a line: the wallet's own types (UserCoinLogType) and the types a feature registers through
 * the reasons of `wallet.credit_coins` / `wallet.charge_coins` (RegisteredCoinLogType) are written the same way.
 */
interface CoinLogType
{
    /** the value stored in user_coin_logs.type */
    public function typeValue(): string;

    /** @return array{sub_type: string, item_name: string, queue_job: ?string} */
    public function meta(): array;

    /** where a recharge of this type came from (CoinsRecharged), null when it is not a recharge */
    public function rechargeSource(): ?string;

    /** the name the user's coin log shows for the type */
    public function title(): string;
}
