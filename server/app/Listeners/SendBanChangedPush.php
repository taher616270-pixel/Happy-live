<?php

namespace App\Listeners;

use App\Events\UserBanChanged;
use App\Models\User;
use App\Services\Notifications\FcmDataPush;
use App\Services\Notifications\FirebasePushProvider;
use App\Services\Notifications\PushProviders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * UserBanChanged as an FCM data message to the banned (or freed) user's device: one data key, `data`, a JSON string with `kind=ban_changed`
 * and the event's own payload (`type`, `seq`, `ban` ...). The app takes the kind out and hands the rest to its ban service, exactly as it did
 * with the old realtime event.
 */
class SendBanChangedPush implements ShouldQueue
{
    use InteractsWithQueue;

    public const KIND = 'ban_changed';

    /** seconds FCM keeps a ban message for a device that is off: later than this the API refusal tells it */
    public const TTL = 600;

    public string $queue = 'notification';

    public int $tries = 3;

    public function handle(UserBanChanged $event): void
    {
        // a different push company than Firebase has no data-message door here: the API refusal is the guarantee
        if (app(PushProviders::class)->active()->key() !== FirebasePushProvider::KEY) {
            return;
        }
        $token = User::query()->whereKey($event->userId)->value('notification_id');
        if (! is_string($token) || $token === '') {
            return;
        }

        // the app's push registry reads `data.data.kind` (the push carries `data` as a JSON string with a `kind` inside)
        $result = FcmDataPush::send([$token], [
            'data' => json_encode(['kind' => self::KIND] + $event->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], 'ban_changed', self::TTL);

        // a failure worth another try (no answer, 429, 5xx) is tried again; a dead token or a refusal is nothing to retry
        if ($result['retry'] && $this->attempts() < $this->tries) {
            $this->release(5);
        }
    }
}
