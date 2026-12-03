<?php

declare(strict_types=1);

namespace Modules\Wallet\Admin;

/**
 * The two money tabs the wallet used to draw in the portals' user profile (country / region / BD): the charge reports and the coin log of the app user. A portal account
 * sees the money of its own account only (owner decision 11-12), so the wallet registers no tab on the portal surfaces any more and the bodies are gone. The keys stay
 * because a portal guard still names the charge tab's address (it answers 403 there whatever the account's permissions).
 */
final class PortalProfileTabs
{
    public const CHARGE = 'charge';
    public const COINS = 'user-coins';
}
