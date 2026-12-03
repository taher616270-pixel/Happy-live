<?php

namespace App\Jobs;

use DateTimeInterface;
use App\Mail\NotificationMail;
use App\Models\User;
use App\Services\Mail\RuntimeMailer;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Bus\Queueable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sends one notification email through the mail server the panel names. Queued: a slow or down mail server never holds the request that raised
 * the event. It carries the user's id, not an address: when it runs it reads the account again, so an address that was changed or never confirmed,
 * a type the user switched off since, or a mail server that was removed, sends nothing. A global limit keeps one burst from flooding the mail server.
 */
class SendNotificationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const LIMITER = 'notification-email';

    /** a delay by the global limit is a release, and a release counts as an attempt: tries would fail a burst's tail silently. So the job lives until retryUntil, and only real exceptions count. */
    public int $tries = 0;

    public int $maxExceptions = 3;

    public function __construct(public readonly int $userId, public readonly string $type, public readonly string $title, public readonly string $text, public readonly string $appName, public readonly ?string $subjectLine = null, public readonly ?string $logoUrl = null, public readonly ?string $language = null)
    {
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    /** \return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    /** \return list<object> */
    public function middleware(): array
    {
        RateLimiter::for(self::LIMITER, fn () => Limit::perMinute(120));

        return [new RateLimited(self::LIMITER)];
    }

    public function handle(RuntimeMailer $mailer): void
    {
        if (! $mailer->configured()) {
            return;
        }
        $user = User::query()->whereKey($this->userId)->first(['id', 'email', 'email_verified_at']);
        $address = $user?->confirmedEmail();
        if ($address === null) {
            return;
        }
        if (NotificationTypes::allowedUserIds([$this->userId], $this->type, NotificationTypes::EMAIL) === []) {
            return;
        }
        $mailer->send($address, new NotificationMail($this->title, $this->text, $this->appName, $this->subjectLine, $this->logoUrl, $this->language));
    }
}
