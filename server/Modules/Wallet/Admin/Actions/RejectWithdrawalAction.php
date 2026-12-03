<?php

namespace Modules\Wallet\Admin\Actions;

class RejectWithdrawalAction extends SettleWithdrawalAction
{
    public $name = 'Reject';

    protected function approved(): bool
    {
        return false;
    }

    protected function question(): string
    {
        return __('Do you want to reject this withdrawal request?');
    }
}
