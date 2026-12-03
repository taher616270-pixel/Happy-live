<?php

namespace Modules\Wallet\Jobs;

use Modules\Wallet\Entities\UserCoinLog;

class LogUserCumulativeCoinProfit extends LogsCoinProfit
{
    protected function writeLog(): void
    {
        $lastLog = UserCoinLog::where('user_id', $this->userId)
            ->orderByDesc('id')
            ->first();

        if (
            $lastLog &&
            $lastLog->type === $this->type &&
            $lastLog->sub_type === $this->subType
        ) {
            $lastLog->update([
                'amount'        => $lastLog->amount + $this->amount,
                'helper_amount' => $lastLog->helper_amount + $this->helperAmount,
                'to_date'       => $this->createdAt,
            ]);
        } else {
            UserCoinLog::create([
                'user_id'       => $this->userId,
                'type'          => $this->type,
                'sub_type'      => $this->subType,
                'amount_before' => $this->amountBefore,
                'amount'        => $this->amount,
                'helper_amount' => $this->helperAmount,
                'item_name'     => $this->itemName,
                'from_date'     => $this->createdAt,
                'to_date'       => $this->createdAt,
            ]);
        }
    }
}
