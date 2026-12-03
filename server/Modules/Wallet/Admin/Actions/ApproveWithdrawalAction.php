<?php

namespace Modules\Wallet\Admin\Actions;

class ApproveWithdrawalAction extends SettleWithdrawalAction
{
    public $name = 'Approved';

    protected function approved(): bool
    {
        return true;
    }

    protected function question(): string
    {
        return __('Are you sure you want to approve this withdrawal?');
    }
}
