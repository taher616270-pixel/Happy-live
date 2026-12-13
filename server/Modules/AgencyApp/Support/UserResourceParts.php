<?php

namespace Modules\AgencyApp\Support;

use App\Http\Resources\Api\V1\ShortUserResource;
use App\Models\User;
use App\Support\UserPayload;

/**
 * The agency keys of the user answers (me, a user card V1/V2, the found user): the base resources used to build them themselves; each
 * answer asks its screen's extras and the agencies answer. Same values as before, a base without the agencies has none of these keys.
 */
final class UserResourceParts
{
    public static function register(): void
    {
        UserPayload::extend('my_data', 'agencies_user', fn (User $user): array => self::myData($user));
        // one value, two names: `stop_transfer_salary` is read by every published APK (default true = fail-closed when absent), so it stays, always present with this feature
        UserPayload::extend('app_setting', 'agencies_user', function (User $user): array {
            $stopEarningsTransfer = settings()->get('transfer_salary') == 0 ? $user->earnings_transfer_enabled : (settings()->get('transfer_salary') == 1 ? true : false); // legacy-alias: 'transfer_salary' is a SETTINGS key (settings table), not the users column

            return [
                'stop_transfer_salary' => $stopEarningsTransfer, // legacy-alias: published APKs read this name (phase 4)
                'stop_earnings_transfer' => $stopEarningsTransfer,
            ];
        });
        UserPayload::extend('user_v1', 'agencies_user', fn (User $user): array => self::userV1($user));
        UserPayload::extend('user_v2', 'agencies_user', fn (User $user): array => self::userV2($user));
        UserPayload::extend('user_search_v1', 'agencies_user', fn (User $user): array => ['is_agent' => $user->is_agent]);
        UserPayload::extend('search_user', 'agencies_user', fn (User $user): array => ['is_agent' => $user->ownAgency !== null]);
        UserPayload::register('search_user_preload', 'agencies_user', fn () => null, fn ($query) => $query->with(['ownAgency']));
        // the user's `user_types` ([0]: none) and `roles` (by name); a list of users asks them by these keys, and their preload reads the agencies
        // the whole page owns, charge and host, in one statement each, not one for each user (the moments' feed read one for each author)
        UserPayload::register('user_types', 'agencies_user', fn (User $user): array => $user->user_types, fn ($query) => $query->with(['shippingAgency', 'ownAgency']));
        UserPayload::register('roles', 'agencies_user', fn (User $user): array => $user->role_names, fn ($query) => $query->with(['shippingAgency', 'ownAgency']));
        UserPayload::extend('show_user', 'agencies_user', fn (User $user): array => [
            'earnings_transfer_enabled' => $user->earnings_transfer_enabled,
            'transfer_salary' => $user->earnings_transfer_enabled, // legacy-alias: an older published build read this name (phase 4 review)
            'user_diamond' => $user->user_diamond,
            'diamonds' => $user->diamond_balance,
        ]);
    }

    private static function myData(User $user): array
    {
        $agency = $user->agency;
        if ($agency) {
            $owner = $agency->app_owner_id == $user->id ? new \stdClass() : new ShortUserResource($agency->owner);
            $agency = [
                'id' => $agency->id,
                'name' => $agency->name,
                'status' => $agency->status,
                'image' => $agency->img,
                'member_count' => $agency->members_count ?? $agency->members()->count(),
                'owner' => $owner,
                'top_stars' => [],
            ];
        } else {
            $agency = (object) [];
        }

        return [
            'is_agency_request' => $user->agencyJoinRequest()->where('status', '!=', 2)->exists(),
            'agency' => $agency,
            'user_agency_status' => $user->ownAgency ? 2 : ($user->agencyUserJob ? 1 : 3),
            'user_types' => $user->user_types,
            // the same roles by name (owner 11-14: separate roles): the apps that read them instead of the numbers
            'roles' => $user->role_names,
            'shipping_agency' => $user->shippingAgency ? [
                'id' => $user->shippingAgency->id,
                'name' => $user->shippingAgency->name ?? '',
                'image' => $user->shippingAgency->img ?? '',
                'complete-transactions' => 0,
                'top_stars' => (object) [],
            ] : null,
        ];
    }

    private static function userV1(User $user): array
    {
        $agency = null;
        if ($user->agency) {
            $agency = [
                'id' => $user->agency->id,
                'name' => $user->agency->name,
                'status' => $user->agency->status,
                'image' => $user->agency->img,
                'member_count' => $user->agency->members_count ?? $user->agency->members()->count(),
                'owner' => [],
            ];
        }

        return [
            'agency' => $agency,
            'is_agent' => $user->is_agent,
            'my_agency' => [],
            'user_types' => $user->user_types,
            'shipping_agency' => $user->shippingAgency ? [
                'id' => $user->shippingAgency->id,
                'name' => $user->shippingAgency->name ?? '',
                'image' => $user->shippingAgency->img ?? '',
                'complete-transactions' => 0,
            ] : null,
        ];
    }

    private static function userV2(User $user): array
    {
        return [
            'is_agent' => $user->is_agent,
            'my_agency' => $user->ownAgency()->select('id', 'name', 'notice', 'status', 'phone', 'url', 'img', 'contents')->first(),
            'user_types' => $user->user_types,
            'shipping_agency' => $user->shippingAgency ? [
                'id' => $user->shippingAgency->id,
                'name' => $user->shippingAgency->name ?? '',
                'image' => $user->shippingAgency->img ?? '',
                'complete-transactions' => $user->shippingAgency->charges?->count() ?? 0,
            ] : null,
        ];
    }
}
