<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;


use App\Support\UserPayload;
/**
 * What the base asks about the wallets of the administrative accounts (a region's and a country's coins) without naming the feature that
 * keeps them: the UserPayload parts the positions register. A server without that feature has no such wallet: no balance, no country
 * of an account, no kill switch, no frozen account.
 *
 *   entity_wallet_balance   subject: the panel account   -> ?int  the coins of the account's entity wallet
 *   entity_country_id       subject: the panel account   -> ?int  the country the account spends and is scoped to
 *   entity_stop_charge_key  subject: 'country'|'region'  -> ?string the settings key of that entity's kill switch
 *   entity_wallet_frozen    subject: an account id, ctx lock -> bool
 */
final class EntityLedger
{
    /** is the owner of the entity wallets installed: without it nothing may spend from them (the kill switch and the freeze live with it) */
    public static function available(): bool
    {
        foreach (["entity_wallet_balance", "entity_stop_charge_key", "entity_wallet_frozen"] as $part) {
            if (! UserPayload::has($part)) {
                return false;
            }
        }

        return true;
    }

    public static function balanceOf(?object $manager): ?int
    {
        $balance = UserPayload::value(null, 'entity_wallet_balance', $manager, null);

        return $balance === null ? null : (int) $balance;
    }

    public static function countryIdOf(?object $manager): ?int
    {
        $id = UserPayload::value(null, 'entity_country_id', $manager, null);

        return $id === null ? null : (int) $id;
    }

    /** the settings key of the entity's kill switch, or null when there is no such entity */
    public static function stopKey(string $entityType): ?string
    {
        $key = UserPayload::value(null, 'entity_stop_charge_key', $entityType, null);

        return is_string($key) && $key !== '' ? $key : null;
    }

    /** is the entity's outbound charging stopped by its kill switch (false without the entity) */
    public static function stopped(string $entityType): bool
    {
        $key = self::stopKey($entityType);

        return $key !== null && \App\Helpers\Common::stopSwitch($key);
    }

    public static function actorWalletFrozen(int $actorAdminId, bool $lock = false): bool
    {
        return (bool) UserPayload::value(null, 'entity_wallet_frozen', $actorAdminId, false, ['lock' => $lock]);
    }
}
