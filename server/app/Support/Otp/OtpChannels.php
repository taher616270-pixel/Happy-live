<?php

namespace App\Support\Otp;

/**
 * The channels a one-time code can be delivered through, by name. A feature registers its own while providers boot; the panel's
 * password recovery offers only what is registered here, and offers nothing when the list is empty.
 */
final class OtpChannels
{
    /** @var array<string, OtpChannel> */
    private static array $channels = [];

    public static function register(string $name, OtpChannel $channel): void
    {
        self::$channels[$name] = $channel;
    }

    public static function get(string $name): ?OtpChannel
    {
        return self::$channels[$name] ?? null;
    }

    /**
     * The first channel that can really deliver (the one a recovery is sent through), or null when none is registered or none is set
     * up. A channel registers whenever its feature is installed, set up or not, so being registered is not being able to send.
     */
    public static function first(): ?OtpChannel
    {
        foreach (self::$channels as $channel) {
            if ($channel->configured()) {
                return $channel;
            }
        }

        return null;
    }

    /** whether any channel can really deliver right now */
    public static function any(): bool
    {
        return self::first() !== null;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::$channels);
    }

    public static function flush(): void
    {
        self::$channels = [];
    }
}
