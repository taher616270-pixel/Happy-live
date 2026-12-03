<?php

declare(strict_types=1);

namespace App\Support\Account;

/** an account's balances could not be recorded as given up (a settler failed, or a feature that keeps balances is switched off): the delete does not happen */
final class AccountForfeitRefused extends \RuntimeException
{
    /** a settler stops the delete on purpose (a pending withdrawal, say): the message is what the admin reads */
    public static function blocked(string $message): self
    {
        return new self($message);
    }

    public static function because(?\Throwable $previous = null): self
    {
        return new self(__('The balances of this account could not be recorded as given up, so nothing was deleted.') , 0, $previous);
    }
}
