<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** the 6-digit code of an account email: confirming a new account, or resetting a password */
class AuthCodeMail extends Mailable
{
    public function __construct(public readonly string $code, public readonly string $purpose, public readonly int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->purpose === 'reset'
            ? config('app.name') . ' - password reset code'
            : config('app.name') . ' - confirm your email');
    }

    public function content(): Content
    {
        $what = $this->purpose === 'reset' ? 'reset your password' : 'confirm your email';

        return new Content(htmlString: '<p>Your code to ' . e($what) . ' is:</p><p style="font-size:24px;letter-spacing:4px"><b>'
            . e($this->code) . '</b></p><p>It works for ' . (int) $this->minutes . ' minutes. If you did not ask for it, ignore this email.</p>');
    }
}
