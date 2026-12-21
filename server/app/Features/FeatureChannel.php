<?php

declare(strict_types=1);

namespace App\Features;

/**
 * Which build of a first-party feature this server accepts: `release` (the default, what Meow Live and every customer runs: only the
 * signature.json of a released version counts) or `dev` (the team's playground, appgo-test: the dev build signed by the team's own key counts
 * too). Set by FEATURES_CHANNEL (config/features.php); any value but `dev` is `release`, so a typo or a missing setting can only close the door.
 */
final class FeatureChannel
{
    public const RELEASE = 'release';

    public const DEV = 'dev';

    /** test seam: the channel read instead of the configuration */
    public static ?string $override = null;

    public static function current(): string
    {
        $value = self::$override ?? self::configured();

        return $value === self::DEV ? self::DEV : self::RELEASE;
    }

    public static function isDev(): bool
    {
        return self::current() === self::DEV;
    }

    /** any value that is not exactly `dev` is the release channel */
    public static function normalize(?string $channel): string
    {
        return $channel === self::DEV ? self::DEV : self::RELEASE;
    }

    private static function configured(): ?string
    {
        $container = \Illuminate\Container\Container::getInstance();
        if ($container->bound('config')) {
            $config = $container->make('config');
            if ($config->has('features.channel')) {
                // the configuration answers (a cached one never reads .env again); a value that is not a string is not dev
                $value = $config->get('features.channel');

                return is_string($value) ? $value : self::RELEASE;
            }
        }
        $env = getenv('FEATURES_CHANNEL');

        return is_string($env) && $env !== '' ? $env : null;
    }
}
