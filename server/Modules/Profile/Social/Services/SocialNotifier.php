<?php

namespace Modules\Profile\Social\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;

/**
 * The push and in-app messages of this feature. Their types (profile.follow, profile.visit_profile), texts and
 * channels are declared in feature.json (slots.notification_types); the base Notifier is the only sender.
 */
class SocialNotifier
{
    /**
     * $visitor looked at the profile of $user. The bell keeps ONE row per visitor and day: the first visit of a day adds it, a return the
     * same day updates that row (dated now, unread again) and pushes again, and a visit on a later day adds a new row (Notifier opts.replace).
     */
    public function visitProfile(User $user, User $visitor): void
    {
        $avatar = \App\Support\Avatar::of($visitor) ?? 'default-avatar.png';
        $icon = getDriverUrl() . '/' . $avatar;

        Notifier::send('profile.visit_profile', $user, ['sender' => $visitor->name], [
            'image' => $avatar,
            'icon' => $icon,
            'fromUserId' => $visitor->id,
            'user' => $visitor,
            'data' => ['image' => $icon, 'user_id' => $user->id],
            'replace' => ['since' => now()->startOfDay()],
        ]);
    }

    public function follow(User $receiver, User $user): void
    {
        $this->follower('profile.follow', $receiver, $user);
    }

    /** $receiver was asked by $sender to be friends; the request id rides in the data so the bell can answer it */
    public function friendRequest(User $receiver, User $sender, int $requestId): void
    {
        $this->request('profile.friend_request', $receiver, $sender, $requestId);
    }

    public function friendRequestAccepted(User $asker, User $accepter): void
    {
        $this->request('profile.friend_request_accepted', $asker, $accepter, null);
    }

    private function request(string $event, User $receiver, User $from, ?int $requestId): void
    {
        $avatar = \App\Support\Avatar::of($from);

        Notifier::send($event, $receiver, ['sender' => $from->name], [
            'image' => $avatar,
            'icon' => getImagePath($avatar),
            'fromUserId' => $from->id,
            'user' => $from,
            'data' => array_filter(['image' => getImagePath($avatar), 'user_id' => $from->id, 'request_id' => $requestId], fn ($v) => $v !== null),
        ]);
    }

    private function follower(string $event, User $receiver, User $user): void
    {
        $avatar = \App\Support\Avatar::of($user);

        Notifier::send($event, $receiver, ['sender' => $user->name], [
            'image' => $avatar,
            'icon' => getImagePath($avatar),
            'fromUserId' => $user->id,
            'user' => $user,
            'data' => ['image' => getImagePath($avatar)],
        ]);
    }
}
