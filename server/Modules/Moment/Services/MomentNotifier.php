<?php

declare(strict_types=1);

namespace Modules\Moment\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;

/**
 * The pushes and inbox messages of the moments: a comment, a like and a gift on someone's moment. Each one is an event of the
 * notification system (slots.notification_types of the feature: moments.comment, moments.like, moments.gift): the admin edits its text in
 * the notification templates, the user switches its type off in his notification settings, and the base Notifier is the only sender, in
 * the recipient's own language. sendSafely: the comment, the like or the gift is already saved (a gift is already paid) when the notice
 * goes, so a failing notice is logged and never undoes it.
 */
class MomentNotifier
{
    /** $sender commented on $moment */
    public function comment($moment, User $sender): void
    {
        if ((int) $moment->user_id === (int) $sender->id) {
            return;
        }

        Notifier::sendSafely('moments.comment', $moment->user, ['sender' => (string) $sender->name], $this->options($sender, $moment->id));
    }

    /** $liker liked $moment */
    public function like($moment, User $liker): void
    {
        if ((int) $moment->user_id === (int) $liker->id || $this->alreadyLiked($moment, $liker)) {
            return;
        }

        Notifier::sendSafely('moments.like', $moment->user, ['sender' => (string) $liker->name], $this->options($liker, $moment->id));
    }

    /** like, unlike, like again is one notice: the author already has the inbox row of this liker for this moment */
    private function alreadyLiked($moment, User $liker): bool
    {
        return \App\Models\OfficialMessage::query()
            ->where('user_id', $moment->user_id)
            ->where('from_user_id', $liker->id)
            ->where('notification_type', 'moment_likes')
            ->where('data->moment_id', (int) $moment->id)
            ->exists();
    }

    /** $sender sent $gift to the author of the moment */
    public function gift(User $sender, $gift, $receiver, $momentId): void
    {
        $image = getImagePath($gift->img);

        Notifier::sendSafely('moments.gift', $receiver, ['sender' => (string) $sender->name, 'gift' => (string) $gift->name], [
            'icon' => $image,
            'image' => \App\Support\Avatar::of($sender),
            'fromUserId' => (int) $sender->id,
            'data' => ['image' => $image, 'moment_id' => $momentId],
        ]);
    }

    /** the sender's picture rides with the push and the notice, and the moment it is about */
    private function options(User $sender, mixed $momentId): array
    {
        $avatar = \App\Support\Avatar::of($sender);

        return ['icon' => $avatar, 'fromUserId' => (int) $sender->id, 'data' => ['image' => getDriverUrl() . '/' . $avatar, 'moment_id' => $momentId]];
    }
}
