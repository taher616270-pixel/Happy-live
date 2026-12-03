<?php

namespace App\Exceptions;

/**
 * A login refused because an account or device ban is in force. Carries the ban
 * snapshot so the auth controller can answer with the one unified ban shape
 * (BanGuard::loginRefusal) instead of a bare 422 string.
 */
class UserBannedException extends \Exception
{
    /** @param  array<string, mixed>  $ban  a BanGuard snapshot entry */
    public function __construct(public readonly array $ban, string $message)
    {
        parent::__construct($message);
    }
}
