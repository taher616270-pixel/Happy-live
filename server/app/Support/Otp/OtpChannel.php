<?php

namespace App\Support\Otp;

/**
 * One way to deliver a one-time code to a phone number (a messaging app, an SMS gateway...). A feature registers its channel in
 * OtpChannels; the base never names one.
 */
interface OtpChannel
{
    /** Hand the code to the delivery service. A failure of the service itself may throw; the caller decides how to answer. */
    public function send(string $phone, string $code): void;

    /** Whether the delivery service has what it needs to send (its credentials or address are set). */
    public function configured(): bool;
}
