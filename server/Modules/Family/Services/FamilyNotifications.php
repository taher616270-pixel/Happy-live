<?php

namespace Modules\Family\Services;

use Modules\Family\Entities\Family;
use App\Models\User;
use App\Services\Notifications\Notifier;

/**
 * The families' push and in-app messages. Every one is a template of the feature (slots.notification_types: families.created,
 * families.request_accepted, families.request_refused, families.member_removed, families.deleted, families.made_admin,
 * families.join_request, families.level_up), so the admin
 * edits the words in the notification templates screen. They go out through Notifier, which writes the inbox row and the push.
 * The messages of an action already taken (a family created, a join request sent, accepted or refused, a member removed or made
 * admin, a family deleted) are sent safely: a send that fails is logged and never turns the action into an error.
 *
 * Each template carries one of the types below, so a user's own switch for the type silences both the push and the in-app row.
 * The types are registered by FamilyServiceProvider.
 */
class FamilyNotifications
{
    /** what the user is told about their own membership: accepted, refused, removed, family deleted, made admin */
    public const MEMBERSHIP = 'families.membership';

    /** someone asks the family owner to join */
    public const JOIN_REQUEST = 'families.join_request';

    /** the family reached a new level */
    public const LEVEL_UP = 'families.level_up';

    public static function removeFamilyUser(Family $family, User $user)
    {
        Notifier::sendSafely('families.member_removed', $user, ['family' => $family->name], ['image' => $family->img, 'icon' => (string) $family->img]);
    }

    public static function adminFamily(Family $family, User $user)
    {
        Notifier::sendSafely('families.made_admin', $user, ['family' => $family->name], ['image' => $family->img, 'icon' => (string) $family->img]);
    }

    public static function acceptUserFamily(Family $family, ?User $user)
    {
        if (!$user)
            return;

        Notifier::sendSafely('families.request_accepted', $user, ['family' => $family->name], ['image' => $family->img, 'icon' => (string) $family->img, 'data' => ['family_id' => $family->id]]);
    }

    public static function refuseUserFamily(Family $family, ?User $user)
    {
        if (!$user)
            return;

        Notifier::sendSafely('families.request_refused', $user, ['family' => $family->name], ['image' => $family->img, 'icon' => (string) $family->img]);
    }

    /** @param int[] $memberIds the members the family had, its owner left out */
    public static function familyDeleted(Family $family, array $memberIds)
    {
        if ($memberIds === [])
            return;

        Notifier::sendSafely('families.deleted', $memberIds, ['family' => $family->name], ['image' => $family->img, 'icon' => (string) $family->img]);
    }

    public static function requestJoinFamily(Family $family, User $user)
    {
        $avatar = \App\Support\Avatar::of($user);

        Notifier::sendSafely('families.join_request', $family->owner?->id, ['family' => $family->name, 'user' => $user->name], ['image' => $avatar, 'icon' => (string) $avatar, 'fromUserId' => $user->id, 'data' => ['family_id' => $family->id]]);
    }

    public static function family(Family $family, User $user)
    {
        Notifier::sendSafely('families.created', $user, ['family' => $family->name], ['image' => $family->img, 'icon' => (string) $family->img, 'data' => ['family_id' => $family->id]]);
    }

    public static function familyLevelUpgrade(int $familyId)
    {
        $family = Family::query()->with(['users' => fn($query) => $query->withoutProfileAppends()->select(['users.id', 'notification_id', 'lan'])])->where('families.id', $familyId)->first();
        if (!$family) {
            return 0;
        }
        $image = getImagePath($family->image);

        Notifier::send('families.level_up', $family->users->pluck('id')->all(), ['family' => $family->name, 'level' => $family->currentLevel ? \Modules\Family\Entities\FamilyLevel::query()->where('exp', '<=', (int) $family->currentLevel->exp)->count() : 0], ['image' => $image, 'icon' => (string) $image, 'data' => ['image' => $image, 'family_id' => $familyId]]);
    }

}
