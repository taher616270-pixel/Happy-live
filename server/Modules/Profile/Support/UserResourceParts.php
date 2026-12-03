<?php

namespace Modules\Profile\Support;

use Modules\Profile\Http\Resources\MultiImageUserResource;
use App\Models\User;
use App\Support\UserPayload;

/** The extra pictures of a profile in the user answers (me, the user cards V1/V2): the base resources read them off the user; same values, no multi_images without this feature. */
final class UserResourceParts
{
    /** screen => the keys it adds (ProfileParts registers them with the other parts of the profile) */
    public static function screens(): array
    {
        return [
            'my_data' => fn (User $user): array => ['multi_images' => $user->images?->select('id', 'img')],
            'user_v1' => fn (User $user): array => ['multi_images' => MultiImageUserResource::collection($user->images)],
            'user_v2' => fn (User $user): array => ['multi_images' => $user->images?->select('img')],
        ];
    }
}
