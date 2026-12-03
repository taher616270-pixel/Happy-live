<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\RealtimeGate;
use Closure;

/**
 * The outside services a feature may need and the base knows how to configure (feature.json: "requires_services": ["pusher"]).
 *
 * A service is not a feature: the base owns its credentials and its settings page, and many features can lean on it. A feature that cannot do
 * its job without one NAMES it in feature.json; installing it still works (feature:install prints a warning) and the panel's Features page
 * shows a "requires" badge on it and a notice with a link while the service is not set up. The code of a feature asks the same question at run
 * time with available(), and the app is told the answer for each service in /config/settings (`services`).
 *
 *   if (ExternalServices::available('pusher')) { ... }
 *
 * One entry per service: its name (a translation key, shown in the panel), the panel URL that sets it up (relative to the panel root, opens the
 * right tab) and the check. A key that is not here is refused by feature:validate.
 */
final class ExternalServices
{
    /** @return array<string,array{label:string,settings:string,configured:Closure():bool}> */
    private static function known(): array
    {
        return [
            'pusher' => [
                'label' => 'external_service_pusher',
                'settings' => 'third-party-settings?svc=tpPusher',
                'configured' => static fn (): bool => RealtimeGate::configured(),
            ],
        ];
    }

    /** @return list<string> the keys a feature may list */
    public static function keys(): array
    {
        return array_keys(self::known());
    }

    public static function exists(string $key): bool
    {
        return isset(self::known()[$key]);
    }

    /** Is the service set up on this server (its credentials are complete)? An unknown key is not available. */
    public static function available(string $key): bool
    {
        $service = self::known()[$key] ?? null;

        return $service !== null && ($service['configured'])();
    }

    /** the keys of $keys that are known and not set up here, in the order given */
    public static function missing(array $keys): array
    {
        return array_values(array_filter(
            array_unique(array_filter($keys, 'is_string')),
            static fn (string $key): bool => self::exists($key) && ! self::available($key)
        ));
    }

    /**
     * The names of the installed features that list $key in requires_services while the service is not set up here: what the service's own settings page tells the
     * developer is waiting for it.
     *
     * @return list<string>
     */
    public static function waiting(string $key, ?\App\Features\FeatureRegistry $registry = null): array
    {
        if (! self::exists($key) || self::available($key)) {
            return [];
        }

        $names = [];
        foreach (($registry ?? \App\Features\FeatureRegistry::make())->all() as $slug => $manifest) {
            if (in_array($key, (array) ($manifest['requires_services'] ?? []), true)) {
                $names[] = \App\Features\FeatureRegistry::displayName($manifest, (string) $slug);
            }
        }

        return $names;
    }

    /** the translated name of a service */
    public static function label(string $key): string
    {
        $service = self::known()[$key] ?? null;

        return $service === null ? $key : (string) __($service['label']);
    }

    /** the panel page that sets a service up */
    public static function settingsUrl(string $key): string
    {
        $service = self::known()[$key] ?? null;

        return $service === null ? '' : admin_url($service['settings']);
    }

    /** what the app is told: every known service and whether it is set up (never a credential) @return array<string,bool> */
    public static function publicMap(): array
    {
        $out = [];
        foreach (self::keys() as $key) {
            $out[$key] = self::available($key);
        }

        return $out;
    }

    /**
     * The services a manifest lists, as the panel and the install draw them: key, translated name, set-up link and whether it is available.
     *
     * @return list<array{key:string,label:string,url:string,available:bool}>
     */
    public static function forManifest(array $manifest): array
    {
        $out = [];
        foreach ((array) ($manifest['requires_services'] ?? []) as $key) {
            if (is_string($key) && self::exists($key)) {
                $out[$key] = ['key' => $key, 'label' => self::label($key), 'url' => self::settingsUrl($key), 'available' => self::available($key)];
            }
        }

        return array_values($out);
    }
}
