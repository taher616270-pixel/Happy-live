<?php

namespace Modules\Wallet\Support;

use App\Models\Admin;
use App\Models\User;

/**
 * The people and agencies a page of charge rows names, read once per request instead of once per row.
 *
 * A charge row's payer and payee are an admin_users, users or agencies row depending on a paired `*_type` token (see
 * InfoTrait::getChargeActorShow), and each grid cell opens a modal that shows the record: Encore builds that modal for EVERY row, so a
 * page of 100 charges would ask for 100 admin accounts with their roles and permissions (three queries each), 100 users, 100 agencies.
 *
 * Two ways in, both per request (held on the request, not in a static: under Octane a worker serves many):
 *  - prefetch($charges): one query per kind for the whole page, called by a grid from its model's collection hook;
 *  - admin()/user()/agency(): what the modal helpers read; an actor that was prefetched costs nothing, one that was not is read once
 *    and remembered, so rows that share an actor (the operator, an agency) cost one lookup together.
 */
final class ChargeActors
{
    private const KEY = 'charge_actors';

    /** the three tables a charge's actor can be in, by the token that says so (the same sets InfoTrait maps) */
    private const PANEL = ['dash', 'admin', 'bd', 'region', 'sub_region', 'country', 'sub_country', 'shipping_super_admin'];

    private const APP = ['user', 'app', 'host'];

    private const AGENCY = ['agency', 'host_agency', 'shipping_agency'];

    /** @var (\Closure(list<int>): \Illuminate\Support\Collection)|null reads agencies by id, keyed by id: the agencies feature sets it from its provider */
    private static ?\Closure $agencyReader = null;

    /** @param \Closure(list<int>): \Illuminate\Support\Collection $read */
    public static function agencyReader(\Closure $read): void
    {
        self::$agencyReader = $read;
    }

    /** @param list<int> $ids @return \Illuminate\Support\Collection<int, object> keyed by id; empty when the agencies feature is not installed */
    private static function agencies(array $ids): \Illuminate\Support\Collection
    {
        return self::$agencyReader === null ? collect() : (self::$agencyReader)($ids);
    }

    /** @param  iterable<\Modules\Wallet\Entities\Charge>  $charges */
    public static function prefetch(iterable $charges): void
    {
        $want = ['admin' => [], 'user' => [], 'agency' => []];

        foreach ($charges as $charge) {
            foreach ([[$charge->charger_id, $charge->charger_type], [$charge->user_id, $charge->user_type]] as [$id, $type]) {
                $kind = self::kindOf($type);
                if ($kind !== null && $id) {
                    $want[$kind][(int) $id] = true;
                }
            }
        }

        $store = self::store();

        foreach (self::missing($store, 'admin', array_keys($want['admin'])) as $ids) {
            $found = Admin::with(['roles', 'permissions'])->whereIn('id', $ids)->get()->keyBy('id');
            foreach ($ids as $id) {
                $store['admin'][$id] = $found[$id] ?? null;
            }
        }
        foreach (self::missing($store, 'user', array_keys($want['user'])) as $ids) {
            $found = User::whereIn('id', $ids)->get()->keyBy('id');
            foreach ($ids as $id) {
                $store['user'][$id] = $found[$id] ?? null;
            }
        }
        foreach (self::missing($store, 'agency', array_keys($want['agency'])) as $ids) {
            $found = self::agencies($ids);
            foreach ($ids as $id) {
                $store['agency'][$id] = $found[$id] ?? null;
            }
        }

        request()->attributes->set(self::KEY, $store);
    }

    /**
     * The regions and countries an entity-ledger page names (a ledger row's user_id is the ENTITY's id, regions.id / countries.id).
     *
     * @param  iterable<\Modules\Wallet\Entities\Charge>  $charges
     */
    public static function prefetchEntities(iterable $charges): void
    {
        $want = ['region' => [], 'country' => []];

        foreach ($charges as $charge) {
            if ((int) $charge->amount_type !== \Modules\Wallet\Entities\Charge::ENTITY_LEDGER || ! $charge->user_id) {
                continue;
            }
            if ($charge->user_type === \Modules\Wallet\Enum\UserTypeEnum::REGION) {
                $want['region'][(int) $charge->user_id] = true;
            } elseif ($charge->user_type === \Modules\Wallet\Enum\UserTypeEnum::COUNTRY) {
                $want['country'][(int) $charge->user_id] = true;
            }
        }

        $store = self::store();
        foreach (self::missing($store, 'region', array_keys($want['region'])) as $ids) {
            $names = \App\Support\FeatureCalls::call('regions.names', [], $ids);
            foreach ($ids as $id) {
                $store['region'][$id] = isset($names[$id]) ? self::regionRow($id, $names[$id]) : null;
            }
        }
        foreach (self::missing($store, 'country', array_keys($want['country'])) as $ids) {
            $found = self::countryRows($ids);
            foreach ($ids as $id) {
                $store['country'][$id] = $found[$id] ?? null;
            }
        }
        request()->attributes->set(self::KEY, $store);
    }

    /** the region's id and name (all a ledger cell shows), or null */
    public static function region($id): ?object
    {
        return self::remember('region', $id, function () use ($id) {
            $id = (int) $id;
            $names = \App\Support\FeatureCalls::call('regions.names', [], [$id]);

            return isset($names[$id]) ? self::regionRow($id, $names[$id]) : null;
        });
    }

    private static function regionRow(int $id, string $name): object
    {
        return (object) ['id' => $id, 'name' => $name];
    }

    /** the country's id, name and flag (all a ledger cell shows), or null; the names are the personal data feature's answer (none without it) */
    public static function country($id): ?object
    {
        return self::remember('country', $id, fn () => self::countryRows([(int) $id])[(int) $id] ?? null);
    }

    /** @param list<int> $ids @return array<int,object> */
    private static function countryRows(array $ids): array
    {
        $rows = [];
        foreach ((array) \App\Support\FeatureCalls::call('countries.names', [], $ids) as $id => $row) {
            $rows[(int) $id] = (object) ['id' => (int) $id, 'name' => $row['name'] ?? '', 'flag' => $row['flag'] ?? ''];
        }

        return $rows;
    }

    /** the panel account with its roles and permissions loaded, or null */
    public static function admin($id): ?Admin
    {
        return self::remember('admin', $id, fn () => Admin::with(['roles', 'permissions'])->find($id));
    }

    public static function user($id): ?User
    {
        return self::remember('user', $id, fn () => User::find($id));
    }

    public static function agency($id): ?object
    {
        return self::remember('agency', $id, fn () => self::agencies([(int) $id])[(int) $id] ?? null);
    }

    private static function kindOf($type): ?string
    {
        $token = is_string($type) ? strtolower(trim($type)) : $type;

        return match (true) {
            is_numeric($token) => 'user',
            in_array($token, self::PANEL, true) => 'admin',
            in_array($token, self::APP, true) => 'user',
            in_array($token, self::AGENCY, true) => 'agency',
            default => null,
        };
    }

    /** @return array<string, array<int, object|null>> */
    private static function store(): array
    {
        return request()->attributes->get(self::KEY, []) + ['admin' => [], 'user' => [], 'agency' => [], 'region' => [], 'country' => []];
    }

    /** @return list<list<int>> the ids not read yet, in chunks of one query */
    private static function missing(array $store, string $kind, array $ids): array
    {
        $ids = array_values(array_filter($ids, fn ($id) => ! array_key_exists($id, $store[$kind])));

        return $ids === [] ? [] : array_chunk($ids, 1000);
    }

    private static function remember(string $kind, $id, \Closure $read): ?object
    {
        $id = (int) $id;
        $store = self::store();

        if (! array_key_exists($id, $store[$kind])) {
            $store[$kind][$id] = $read();
            request()->attributes->set(self::KEY, $store);
        }

        return $store[$kind][$id];
    }
}
