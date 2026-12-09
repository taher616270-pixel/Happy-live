<?php

namespace Modules\AgencyApp\Support;

use App\Http\Resources\Api\V1\MiniUserResource;
use App\Models\User;
use App\Support\UserInfoSections;
use App\Support\UserPayload;

/** The agency and the shipping agency in the rooms tab of a profile (GET api/users/rooms): moved as they were from the base UserDataHelper. */
class ProfileRoomsParts
{
    public static function register(): void
    {
        UserInfoSections::relations('profile_rooms', 'agencies', ['agency.owner', 'agency.members', 'shippingAgency.charges']);
        UserPayload::extend('profile_rooms', 'agencies', fn (User $user): array => [
            'agency'          => self::formatAgency($user) ?? [],
            'shipping_agency' => self::formatShippingAgency($user) ?? [],
        ]);
    }

    public static function formatAgency(User $user): ?array
    {
        if (!$user->agency) return null;

        $owner = $user->agency->app_owner_id == $user->id
            ? new \stdClass()
            : new MiniUserResource($user->agency->owner);

        return [
            'id'           => $user->agency->id,
            'name'         => $user->agency->name,
            'status'       => $user->agency->status,
            'image'        => $user->agency->img,
            'member_count' => $user->agency->members?->count() ?? 0,
            'owner'        => $owner,
        ];
    }

    public static function formatShippingAgency(User $user): ?array
    {
        if (!$user->shippingAgency) return null;

        return [
            "id"                    => $user->shippingAgency->id,
            "name"                  => $user->shippingAgency->name ?? '',
            "image"                 => $user->shippingAgency->img ?? '',
            "complete-transactions" => $user->shippingAgency->charges?->count() ?? 0,
        ];
    }
}
