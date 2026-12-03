<?php

namespace App\Jobs;

use App\Mail\PanelPasswordResetMail;
use App\Services\Mail\RuntimeMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends the panel password-reset link after the answer has gone, so a slow mail server cannot tell a known address from an unknown one
 * by timing. A queue job (not afterResponse): on a long-lived app a closure left on the application would send the link again on
 * every later request. tries = 1: a mail that may have gone out is never repeated. It carries the live link, so the payload is encrypted
 * (Redis and failed_jobs never hold the token in the clear), and a failure is logged without the link.
 *
 * Needs a real queue: under QUEUE_CONNECTION=sync it runs inside the request, and the time the mail server takes comes back to the caller.
 */
class SendPanelPasswordResetMailJob implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $email, public readonly string $link, public readonly int $minutes, public readonly string $locale)
    {
        $this->onQueue('notification');
    }

    public function handle(RuntimeMailer $mailer): void
    {
        try {
            $mailer->send($this->email, (new PanelPasswordResetMail($this->link, $this->minutes))->locale($this->locale));
        } catch (\Throwable $e) {
            \Log::error('panel password reset mail not sent', \App\Support\FailureForLog::of($e));
        }
    }
}
