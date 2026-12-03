<?php

declare(strict_types=1);

namespace App\Errors;

use App\Features\FeatureRegistry;

/**
 * Every error the API can answer with has ONE stable code, a status and a translated message. The app reads `code`
 * (logic) and `message` (what the user sees, already in the user's language); neither side parses the other.
 *
 * Two owners, kept apart on purpose:
 *  - the base owns the codes below (`common.*`, `auth.*`, `area.*`...). Their texts live in resources/lang/{lang}/errors.php.
 *  - a feature owns the codes that start with its slug, declared in feature.json (`slots.errors`), and their texts live in the
 *    feature's own lang namespace. The base never carries a feature's text,
 *    and a feature that is not installed contributes nothing to the catalog.
 */
final class ErrorCatalog
{
    /** @var array<string, array{0:int, 1:string}> code => [default HTTP status, message key] */
    public const BASE = [
        // anything, anywhere
        'common.validation'      => [422, 'errors.common.validation'],
        'common.not_found'       => [404, 'errors.common.not_found'],
        'common.forbidden'       => [403, 'errors.common.forbidden'],
        'common.unauthenticated' => [401, 'errors.common.unauthenticated'],
        'common.throttled'       => [429, 'errors.common.throttled'],
        'common.bad_request'     => [400, 'errors.common.bad_request'],
        'common.method_not_allowed' => [405, 'errors.common.method_not_allowed'],
        'common.page_expired'    => [419, 'errors.common.page_expired'],
        'common.refused'         => [422, 'errors.common.refused'],
        'common.unavailable'     => [503, 'errors.common.unavailable'],
        'common.server_error'    => [500, 'errors.common.server_error'],
        // login
        'auth.invalid_code'          => [422, 'errors.auth.invalid_code'],
        'auth.invalid_login_method'  => [422, 'errors.auth.invalid_login_method'],
        'auth.login_method_already_linked' => [422, 'errors.auth.login_method_already_linked'],
        'auth.email_not_configured'  => [503, 'errors.auth.email_not_configured'],
        'auth.email_send_failed'     => [503, 'errors.auth.email_send_failed'],
    ];

    /** @var array<string, array{slug:string, key:string, status:int}>|null feature code => declaration, for the features installed in this process */
    private static ?array $features = null;

    public static function has(string $code): bool
    {
        return isset(self::BASE[$code]) || isset(self::features()[$code]);
    }

    public static function isBase(string $code): bool
    {
        return isset(self::BASE[$code]);
    }

    public static function status(string $code): int
    {
        return self::BASE[$code][0] ?? self::features()[$code]['status'] ?? 500;
    }

    public static function messageKey(string $code): string
    {
        return self::BASE[$code][1] ?? self::features()[$code]['key'] ?? self::BASE['common.server_error'][1];
    }

    /**
     * The message of a code in the language of the request. A key with no text in that language falls back to the app's fallback
     * language (Laravel does it); a code with no text anywhere answers with the generic server error rather than the raw key.
     *
     * @param array<string, scalar> $vars
     */
    public static function message(string $code, array $vars = []): string
    {
        $key = self::messageKey($code);
        $text = (string) __($key, $vars);

        return $text === $key ? (string) __(self::BASE['common.server_error'][1]) : $text;
    }

    /** @return array<string, array{slug:string, key:string, status:int}> */
    public static function features(): array
    {
        if (self::$features !== null) {
            return self::$features;
        }

        $out = [];
        foreach (FeatureRegistry::make()->all() as $slug => $manifest) {
            foreach ((array) ($manifest['slots']['errors'] ?? []) as $item) {
                if (is_array($item) && is_string($item['code'] ?? null) && is_string($item['message_key'] ?? null)) {
                    $out[$item['code']] = ['slug' => (string) $slug, 'key' => $item['message_key'], 'status' => (int) ($item['status'] ?? 422)];
                }
            }
        }

        return self::$features = $out;
    }

}
