<?php

namespace App\Jobs;

use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\AdminWebPushToken;
use App\Services\Notifications\AdminNotificationTypes;
use App\Services\Notifications\FcmDataPush;
use App\Services\Notifications\FirebasePushProvider;
use App\Services\Notifications\PushProviders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One staff notification to the browsers of the panel's staff, as an FCM data message (the page decides: the open page updates the bell, the
 * service worker draws the system notification when no panel page is in front). `silent` = the bell only: an open page still updates, a
 * closed browser shows nothing. A browser FCM could not be reached for (no answer, 429, 5xx) is sent to again, alone, a few times.
 */
class SendFirebaseNotificationsToAdmins implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const ATTEMPTS = 3;

    /**
     * @param  list<string>|null  $onlyTokens  a retry: just the browsers the last attempt could not reach
     */
    public function __construct(
        protected string $title,
        protected ?string $body = null,
        /** the staff type key of the event: the admins who switched it off (My notification settings) are left out */
        protected ?string $typeKey = null,
        protected ?int $notificationId = null,
        protected bool $silent = false,
        protected ?array $onlyTokens = null,
        protected int $attempt = 1,
    ) {
    }

    public function handle(): void
    {
        $tokens = $this->onlyTokens === null ? $this->tokens() : array_values(array_intersect($this->onlyTokens, $this->tokens()));
        if ($tokens === []) {
            return;
        }

        $provider = app(PushProviders::class)->active();
        if ($provider->key() !== FirebasePushProvider::KEY) {
            // another push company than Firebase: its own sender takes the staff's tokens (a bell-only event has no system notification to draw)
            if (! $this->silent && $provider->configured()) {
                $provider->send($tokens, __($this->title), (string) __($this->body), ['click_action' => $this->path()]);
            }

            return;
        }

        $result = FcmDataPush::send($tokens, [
            'kind' => 'admin_bell',
            'id' => $this->notificationId,
            'type' => $this->typeKey,
            'title' => __($this->title),
            'message' => $this->body === null ? '' : __($this->body),
            'url' => $this->path(),
            'silent' => $this->silent,
        ], 'admin_bell');

        foreach ($result['gone'] as $token) {
            AdminWebPushToken::forget($token);
        }

        if ($result['retryTokens'] !== [] && $this->attempt < self::ATTEMPTS) {
            static::dispatch($this->title, $this->body, $this->typeKey, $this->notificationId, $this->silent, $result['retryTokens'], $this->attempt + 1)
                ->delay(now()->addSeconds(10 * $this->attempt))->onQueue('notification');
        }
    }

    /** the panel path (no host: the browser opens it on the panel's own origin) of the notification's page */
    private function path(): string
    {
        return $this->notificationId === null ? '' : (string) parse_url(admin_url('notifications/' . $this->notificationId), PHP_URL_PATH);
    }

    /** @return list<string> the browsers of the staff, without the ones whose owner switched this event's type off */
    private function tokens(): array
    {
        $locked = $this->typeKey === null ? [] : AdminNotificationTypes::lockedAdminIds($this->typeKey);

        // a row addressed to one staff member (admin_id) goes to that member's browsers alone
        $owner = $this->notificationId === null ? null : AdminNotification::query()->whereKey($this->notificationId)->value('admin_id');

        return AdminWebPushToken::query()
            ->whereIn('admin_id', Admin::where('type', 'employee')
                ->when($owner !== null, fn ($q) => $q->where('id', $owner))
                ->when($locked !== [], fn ($q) => $q->whereNotIn('id', $locked))->select('id'))
            ->pluck('token')->all();
    }
}
