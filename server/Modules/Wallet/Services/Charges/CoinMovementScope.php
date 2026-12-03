<?php

namespace Modules\Wallet\Services\Charges;

/**
 * Id sets a CoinMovementQuery needs, precomputed by the caller. Deliberately
 * NOT re-derived inside CoinMovementQuery: the region-vs-country hierarchy
 * resolution lives behind the AdminRecordScope port (accountScope(): the team,
 * the territory and the entities of one account, answered by the regions and
 * countries feature), and duplicating it here would be exactly the kind of
 * shared-scope-predicate collapse RegionCountryDedupTraitGuardTest exists to
 * catch (see Modules/Wallet/Admin/Concerns/ChargePortalTrait.php). Every
 * builder takes that array and is closed on anything else: a kind that is not
 * the builder's own (a platform account, 'none', the other portal) is the EMPTY
 * scope, which CoinMovementQuery turns into no rows.
 *
 * Two shapes, never mixed:
 *  - "territory" (forRegionTerritory/forCountryTerritory): every movement
 *    touching the portal's whole territory (its own team + every agency/user/
 *    bd resolved by their own country_id) — for the "شحنات التطبيق" ledger.
 *  - "entity" (forRegionEntity/forCountryEntity): the entity's OWN wallet
 *    movements only (no agency/user/bd territory rows) — for the "محفظة"
 *    page. countryIds is deliberately empty here: it is what
 *    CoinMovementQuery uses to pull in territory-only rows.
 */
final class CoinMovementScope
{
    /**
     * @param  int[]  $adminIds          admin_users ids owning outgoing rows (charges.charger_id) and shipping_admin_transactions.sender_id
     * @param  int[]  $countryIds        countries.id — resolves agency/host_agency/user/bd counterpart rows and shipping_admin_transactions.country_id (CHARGE_OUT leg only, see CoinMovementQuery)
     * @param  int[]  $regionEntityIds   regions.id — entity-ledger rows addressed to this region entity
     * @param  int[]  $countryEntityIds  countries.id — entity-ledger rows addressed to this country entity
     */
    public function __construct(
        public readonly array $adminIds = [],
        public readonly array $countryIds = [],
        public readonly array $regionEntityIds = [],
        public readonly array $countryEntityIds = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->adminIds === []
            && $this->countryIds === []
            && $this->regionEntityIds === []
            && $this->countryEntityIds === [];
    }

    /**
     * Region portal, whole territory: the region's own team + every country under it (and their teams).
     *
     * @param  array  $account  AdminRecordScope::accountScope() of the region account (or of one of its sub accounts)
     */
    public static function forRegionTerritory(array $account): self
    {
        if (! in_array($account['kind'] ?? null, ['region', 'sub_region'], true)) {
            return new self();
        }

        $countryIds = self::positive($account['area_ids'] ?? []);

        return new self(
            adminIds: self::positive($account['territory_admin_ids'] ?? []),
            countryIds: $countryIds,
            regionEntityIds: self::positive([$account['region_entity_id'] ?? 0]),
            countryEntityIds: $countryIds,
        );
    }

    /**
     * Country portal, whole territory: the country's own team (a country has no sub-territory of its own besides its sub_country accounts).
     *
     * @param  array  $account  AdminRecordScope::accountScope() of the country account (or of one of its sub accounts)
     */
    public static function forCountryTerritory(array $account): self
    {
        if (! in_array($account['kind'] ?? null, ['country', 'sub_country'], true)) {
            return new self();
        }

        $countryIds = self::positive([$account['country_entity_id'] ?? 0]);

        return new self(
            adminIds: self::positive($account['team_admin_ids'] ?? []),
            countryIds: $countryIds,
            regionEntityIds: [],
            countryEntityIds: $countryIds,
        );
    }

    /**
     * Region entity's OWN wallet only — no agency/user/bd territory rows.
     *
     * @param  array  $account  AdminRecordScope::accountScope() of the region account (or of one of its sub accounts)
     */
    public static function forRegionEntity(array $account): self
    {
        if (! in_array($account['kind'] ?? null, ['region', 'sub_region'], true)) {
            return new self();
        }

        return new self(
            adminIds: self::positive($account['team_admin_ids'] ?? []),
            countryIds: [],
            regionEntityIds: self::positive([$account['region_entity_id'] ?? 0]),
            countryEntityIds: [],
        );
    }

    /**
     * Country entity's OWN wallet only.
     *
     * @param  array     $account          AdminRecordScope::accountScope() of the country account (or of one of its sub accounts)
     * @param  int|null  $walletCountryId  the country whose wallet the account actually spends (EntityWalletService::countryFor($account)),
     *                                     so the ledger shown is always the ledger of the wallet debited; null = the territory's own country
     */
    public static function forCountryEntity(array $account, ?int $walletCountryId = null): self
    {
        if (! in_array($account['kind'] ?? null, ['country', 'sub_country'], true)) {
            return new self();
        }

        return new self(
            adminIds: self::positive($account['team_admin_ids'] ?? []),
            countryIds: [],
            regionEntityIds: [],
            countryEntityIds: self::positive([$walletCountryId ?: ($account['country_entity_id'] ?? 0)]),
        );
    }

    /** the ids that name a row: 0 is the "reaches nothing" sentinel of the port and never a row */
    private static function positive(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0)));
    }
}
