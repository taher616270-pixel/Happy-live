<?php

namespace App\Mail;

use App\Services\Notifications\EmailLayout;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The email copy of an in-app notification: the subject, a header, the text, the app's logo and the name of the app (EmailLayout). No links and no
 * tracking pixel, so nothing in it can be turned into a phishing page or tell a sender who opened it. $title is the header; the subject is its own
 * text and, when none is given, the title.
 */
class NotificationMail extends Mailable
{
    public function __construct(
        public readonly string $title,
        public readonly string $text,
        public readonly string $appName,
        public readonly ?string $subjectLine = null,
        public readonly ?string $logoUrl = null,
        public readonly ?string $language = null,
    ) {
    }

    public function envelope(): Envelope
    {
        $subject = trim((string) $this->subjectLine) !== '' ? (string) $this->subjectLine : $this->title;

        return new Envelope(subject: trim(preg_replace('/[\r\n]+/', ' ', $subject)));
    }

    public function content(): Content
    {
        return new Content(htmlString: EmailLayout::html($this->title, $this->text, $this->appName, $this->logoUrl, $this->language));
    }
}
