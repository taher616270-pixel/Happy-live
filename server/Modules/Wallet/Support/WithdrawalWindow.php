<?php

namespace Modules\Wallet\Support;

// The days of the month of the withdrawal are the base's (App\Support\Withdrawal\WithdrawalWindow). This name is the SAME class (an alias): a feature that still
// names the wallet's class asks the same code.
class_alias(\App\Support\Withdrawal\WithdrawalWindow::class, __NAMESPACE__ . '\WithdrawalWindow');
