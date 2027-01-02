<?php

namespace Modules\Family\Services;

use App\Helpers\Common;
use App\Models\User;
use Modules\Family\Entities\Family;

/**
 * The family's part of the answers the base builds about a user. The base asks for each part by key (UserPayload /
 * FeatureCalls) and owns the shape of its own response. Without the feature the base leaves the keys out.
 */
final class FamilyPayloads
{
    /** MyDataResource: the signed-in user's own family block, the id the app keeps, and the price of opening one. */
    public static function myData(User $user): array
    {
        $family = $user->family;
        $f = null;

        if ($family) {
            $f = [
                'owner_id' => $family->user_id,
                'family_name' => $family->name,
                'max_num' => $family->num,
                'img' => $family->image,
                // Active members + the owner: same definition as FamilyResource.
                'num_of_members' => ($family->members_count
                    ?? $family->members()->count()) + 1,
                'level' => $family->level,
                'top_stars' => [],
            ];
        }

        return [
            'family_id' => $f == null ? null : @$user->family_id,
            'family_data' => $f,
            'family_price' => Common::getConfig('family_price') ?? 0,
        ];
    }

    /** DataUserResource (a profile as another user sees it). */
    public static function profile(User $user): array
    {
        $family = $user->family;
        $f = null;

        if ($family) {
            $f = [
                'id' => $family->id,
                'owner_id' => $family->user_id,
                'family_name' => $family->name ?? '',
                'max_num' => $family->num ?? 0,
                'img' => $family->image,
                'num_of_members' => $family->members_count,
                'level' => $family->level,
            ];
        }

        return ['family_data' => $f];
    }

    /** V1 UserResource. */
    public static function userV1(User $user): array
    {
        $f = null;
        if ($user->family) {
            // Same definition as the family page (FamilyResource): active members + the owner. Uses withCount when
            // eager-loaded, else counts.
            $memberCount = $user->family->members_count
                ?? $user->family->members()->count();

            $f = [
                'owner_id' => $user->family->user_id,
                'family_name' => $user->family->name,
                'img' => $user->family->image,
                'num_of_members' => $memberCount + 1,
            ];
        }

        return ['family_id' => $user->family_id, 'family_data' => $f];
    }

    /** V2 UserResource. */
    public static function userV2(User $user): array
    {
        $f = null;
        $family = @$user->family;
        if ($family) {
            $f = [
                'owner_id' => $family->user_id,
                'family_name' => $family->name,
                'img' => $family->image,
                'num_of_members' => $family->members_count,
            ];
        }

        return ['family_id' => @$user->family_id, 'family_data' => @$f];
    }

    /**
     * The one read the families offer other features (FeatureCalls 'family.card'): the family a user belongs to, or null.
     * `members` counts the accepted members and admins plus the owner.
     *
     * @return array{id:int,name:string,image:string,owner_id:int,members:int,level:array}|null
     */
    public static function card(int $userId): ?array
    {
        $familyId = User::query()->whereKey($userId)->value('family_id');
        if (! $familyId) {
            return null;
        }
        $family = Family::query()->find($familyId);
        if ($family === null) {
            return null;
        }

        return [
            'id' => (int) $family->id,
            'name' => (string) $family->name,
            'image' => (string) $family->image,
            'owner_id' => (int) $family->user_id,
            'members' => $family->allMembers()->count() + 1,
            'level' => $family->level,
        ];
    }
}
