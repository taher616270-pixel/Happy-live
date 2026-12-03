<?php

namespace Modules\Wallet\Services\Charges;

use Modules\Wallet\Enum\UserTypeEnum;

/**
 * Formats the party of a charge row (the payer or the payee) into the name/image/url shape shared by admin grids and API
 * resources. Read-only: no writes, no money movement.
 */
class ChargePartyPresenter
{
    public static function getChargerInfo($resource)
    {
        $prefix = self::prefix();

        return match ($resource->charger_type) {
            'dash' => self::panelAccount($resource->admin, 'admin/auth/users/'),
            UserTypeEnum::REGION => self::panelAccount($resource->regionAccount, 'admin/auth/users/'),
            UserTypeEnum::SUB_REGION => self::panelAccount($resource->subRegionAccount, $prefix . '/auth/users/'),
            UserTypeEnum::SUB_COUNTRY => self::panelAccount($resource->subCountryAccount, $prefix . '/auth/users/'),
            UserTypeEnum::COUNTRY => self::countryAccount($resource->countryAccount, $prefix),
            'agency' => self::agency($resource->senderShippingAgency, 'agency', 'admin/shipping-agencies/profile/'),
            'host_agency' => self::agency($resource->senderAgency, 'host_agency', 'admin/agencies/profile/', true),
            'bd' => self::party([
                'name' => \App\Support\Identity\AccountName::of($resource->bd),
                'image' => $resource->bd->avatar ?? '',
                'uid' => $resource->bd->id ?? '',
                'id' => $resource->bd->id ?? '',
                'type' => 'bd',
                'url' => $resource->bd ? url("admin/usersBd/{$resource->bd->id}") : '#',
            ]),
            'user' => self::user($resource->senderUser, 'admin'),
            default => self::party(['type_name' => '']),
        };
    }

    public static function getReceiverInfo($resource)
    {
        $prefix = self::prefix();

        if ((int) $resource->amount_type === \Modules\Wallet\Entities\Charge::ENTITY_LEDGER) {
            $entity = match ($resource->user_type) {
                UserTypeEnum::REGION => self::entity(\Modules\Wallet\Support\ChargeActors::region($resource->user_id), 'region_entity', ''),
                UserTypeEnum::COUNTRY => self::entity(\Modules\Wallet\Support\ChargeActors::country($resource->user_id), 'country_entity', 'flag'),
                default => null,
            };
            if ($entity !== null) {
                return $entity;
            }
        }

        return match ($resource->user_type) {
            'agency' => self::agency($resource->receiveragency, 'agency', $prefix . '/shipping-agencies/profile/'),
            UserTypeEnum::SUB_REGION => self::receiverAccount($resource->receiverSubRegion, 'sub_area_manager', $prefix . '/shipping-agencies/profile/'),
            UserTypeEnum::COUNTRY => self::receiverAccount($resource->receiverCountryAccount, 'super_admin', $prefix . '/shipping-agencies/profile/'),
            UserTypeEnum::SUB_COUNTRY => self::receiverAccount($resource->receiverSubCountry, 'sub_super_admin', $prefix . '/users/profile/'),
            'user' => self::user($resource->receiver, $prefix),
            default => self::party(),
        };
    }

    /** the nine keys every party carries; what a type does not name stays empty */
    private static function party(array $named = [], array $ownerFields = []): array
    {
        return array_merge([
            'name' => '', 'image' => '', 'uid' => '', 'id' => '', 'type' => '', 'url' => '#',
            'image_color' => null, 'id_image' => '', 'colored_name' => '',
        ], $named, $ownerFields);
    }

    private static function prefix(): string
    {
        return request()->is('country/*') ? 'country' : (request()->is('region/*') ? 'region' : 'admin');
    }

    /** an account of the panel (admin_users): a 'dash' party linked to $path followed by its id */
    private static function panelAccount(?object $account, string $path): array
    {
        return self::party([
            'name' => $account->name ?? '',
            'image' => $account->avatar ?? '',
            'uid' => $account->id ?? '',
            'id' => $account->id ?? '',
            'type' => 'dash',
            'url' => $account ? url($path . $account->id) : '#',
        ]);
    }

    private static function countryAccount(?object $account, string $prefix): array
    {
        $linkedUser = $account?->appUser;

        return self::party([
            'name' => $linkedUser ? __(':name (Country Manager)', ['name' => $linkedUser->name]) : ($account->name ?? ''),
            'image' => \App\Support\Avatar::of($linkedUser) ?? ($account->avatar ?? ''),
            'uid' => $linkedUser->uid ?? ($account->id ?? ''),
            'id' => $account->id ?? '',
            'type' => 'dash',
            'url' => $account ? url($prefix . "/auth/users/{$account->id}") : '#',
        ], \App\Support\UserIdFields::fields($linkedUser));
    }

    /** a shipping agency or a host agency, with the fields of its owner; a host agency also carries the owner's coloured name */
    private static function agency(?object $agency, string $type, string $path, bool $colored = false): array
    {
        $owner = $agency->owner ?? null;

        return self::party([
            'name' => $agency->name ?? '',
            'image' => $agency->img ?? '',
            'uid' => $agency->id ?? '',
            'id' => $agency->id ?? '',
            'type' => $type,
            'url' => $agency ? url($path . $agency->id) : '#',
            'colored_name' => $colored ? self::coloredName($owner->id ?? null) : '',
        ], \App\Support\UserIdFields::fields($owner));
    }

    private static function receiverAccount(?object $account, string $type, string $path): array
    {
        return self::party([
            'name' => \App\Support\Identity\AccountName::of($account),
            'image' => $account->avatar ?? '',
            'uid' => $account->id ?? '',
            'id' => $account->id ?? '',
            'type' => $type,
            'url' => $account ? url($path . $account->id) : '#',
        ], \App\Support\UserIdFields::fields($account->owner ?? null));
    }

    /** a party of the entity ledger: user_id holds the ENTITY id (regions.id / countries.id), not an admin_users id */
    private static function entity(?object $entity, string $type, string $imageColumn): array
    {
        return self::party([
            'name' => $entity?->name ?? '',
            'image' => $imageColumn !== '' ? ($entity?->{$imageColumn} ?? '') : '',
            'uid' => $entity?->id ?? '',
            'id' => $entity?->id ?? '',
            'type' => $type,
        ]);
    }

    private static function user(?object $user, string $prefix): array
    {
        return self::party([
            'name' => $user->name ?? '',
            'image' => \App\Support\Avatar::of($user) ?? '',
            'uid' => $user->uid ?? '',
            'id' => $user->id ?? '',
            'type' => 'user',
            'url' => $user ? url($prefix . "/users/{$user->id}") : '#',
            'colored_name' => self::coloredName($user->id ?? null),
        ], \App\Support\UserIdFields::fields($user));
    }

    private static function coloredName($userId): string
    {
        if (! $userId || ! ColorNamePacks::has($userId)) {
            return '';
        }
        $name = \App\Support\FeatureCalls::call('vip.card', '', 'ware', $userId, ['type' => 18, 'item' => 'color', 'isLatest' => false]);

        return is_string($name) ? $name : '';
    }

    /**
     * chargerRelationsQuery() plus what the presenter reads off the parties' owners, so a page of rows
     * costs one query per relation instead of several per row.
     */
    public static function pageRelations(): array
    {
        return self::chargerRelationsQuery();
    }

    /**
     * What a loaded page of Charge rows still needs before it is drawn: the polymorphic `receiver` relation (it cannot be eager-loaded
     * across mixed rows) is filled from the user the page already loaded, and the coloured-name packs are asked once.
     *
     * @param  iterable<\Modules\Wallet\Entities\Charge>  $charges
     */
    public static function preparePage(iterable $charges): void
    {
        foreach ($charges as $charge) {
            if ($charge->user_type === 'user' && $charge->relationLoaded('receiverUser')) {
                $charge->setRelation('receiver', $charge->receiverUser);
            }
        }

        ColorNamePacks::prefetchForCharges($charges);
        \Modules\Wallet\Support\ChargeActors::prefetchEntities($charges);
    }

    public static function chargerRelationsQuery()
    {
        return \Modules\Wallet\Entities\Charge::existingRelations([
            'admin',
            'bd',
            'senderUser',
            'senderUser.profile',
            'senderAgency',
            'senderShippingAgency',
            'countryAccount.appUser.profile',
            'receiverUser',
            'receiverUser.profile',
            'receiveragency',
        ]);
    }
}
