<?php

namespace App\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Laravel\Octane\Events\TickReceived;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        \App\Events\UserBanChanged::class => [
            \App\Listeners\SendBanChangedPush::class,
        ],
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        TickReceived::class => [
            \App\Listeners\OctaneRefreshCacheListener::class,
            // OctaneBroadcasterRefreshListener moved to config/octane.php
        ],
        // a queue:work worker reuses its DB
        // connections across jobs in one long-lived process, same as an
        // Octane worker reuses them across requests (config/octane.php's
        // Capture.../CloseLeakedTransactionsAfterOctaneRequest pair).
        // JobProcessing captures the baseline before the job runs; JobProcessed
        // (success) and JobExceptionOccurred (fired for every exception during
        // handle(), before Laravel decides to retry or mark it failed) both
        // close whatever the job leaked above that baseline - JobFailed alone
        // would miss a job that gets retried and leaks again each attempt.
        JobProcessing::class => [
            [\App\Listeners\CloseLeakedTransactionsAfterJob::class, 'handleProcessing'],
        ],
        JobProcessed::class => [
            [\App\Listeners\CloseLeakedTransactionsAfterJob::class, 'handleProcessed'],
        ],
        JobExceptionOccurred::class => [
            [\App\Listeners\CloseLeakedTransactionsAfterJob::class, 'handleExceptionOccurred'],
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        parent::boot();
    }
}
