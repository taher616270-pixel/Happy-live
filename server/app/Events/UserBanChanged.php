<?php

namespace App\Events;

/**
 * Tells one user's app, the same second, that a ban was applied or lifted: App\Listeners\SendBanChangedPush sends it as a high-priority
 * FCM data message to the user's device, so it lands in the foreground and in the background. `payload` is the contract in
 * ban-api-contract.md: `type` is account_banned | restriction_applied | ban_lifted. The API refusal on the next request stays as the guarantee.
 */
class UserBanChanged
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(public int $userId, public array $payload)
    {
    }
}
