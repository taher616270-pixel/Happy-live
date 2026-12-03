<?php

namespace App\Mail;

use App\Services\SettingsService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** the test email of Third Party > Email Settings: one line, in the panel's language, that proves the mail server delivers */
class MailSettingsTestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Test email from :app', ['app' => $this->app()]));
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>' . e(__('Your mail server works: this test email was sent from the control panel of :app.', ['app' => $this->app()])) . '</p>');
    }

    private function app(): string
    {
        return (string) (SettingsService::brandName(app()->getLocale()) ?: config('app.name'));
    }
}
