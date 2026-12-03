<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** the link that lets the holder of a panel account choose a new password (one use, short life) */
class PanelPasswordResetMail extends Mailable
{
    public function __construct(public readonly string $link, public readonly int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('dashboard.password_reset.mail_subject', ['app' => (string) config('app.name')]));
    }

    public function content(): Content
    {
        $isRtl = \App\Models\Language::isRtl(app()->getLocale());

        return new Content(htmlString: '<div dir="' . ($isRtl ? 'rtl' : 'ltr') . '"><p>' . e(__('dashboard.password_reset.mail_intro')) . '</p>'
            . '<p><a href="' . e($this->link) . '">' . e(__('dashboard.password_reset.mail_button')) . '</a></p>'
            . '<p>' . e(__('dashboard.password_reset.mail_expiry', ['minutes' => $this->minutes])) . '</p>'
            . '<p>' . e(__('dashboard.password_reset.mail_ignore')) . '</p></div>');
    }
}
