<?php

namespace Modules\Wallet\Jobs;

use Modules\Wallet\Entities\UserCoinLog;

class LogUserCoinProfit extends LogsCoinProfit
{
    protected function writeLog(): void
    {
        UserCoinLog::create([
            'user_id'       => $this->userId,
            'type'          => $this->type,
            'sub_type'      => $this->subType,
            'amount_before' => $this->amountBefore,
            'amount'        => $this->amount,
            'helper_amount' => $this->helperAmount ?? 0,
            'item_name'     => $this->itemName,
            'from_date'     => $this->createdAt,
            'to_date'       => $this->createdAt,
        ]);
    }
}
