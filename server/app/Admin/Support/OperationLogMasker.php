<?php

namespace App\Admin\Support;

/**
 * Masks secret values in admin operation-log input before it is persisted
 * (and retroactively via admin:mask-operation-log-secrets). The panel logs
 * the FULL request input of every admin POST, which used to store admin
 * passwords and third-party secrets in plaintext.
 *
 * Bare "key" is intentionally NOT matched: it is a functional identifier
 * field on catalogue / notification-template forms. Only "*_key" (with the
 * underscore) is treated as sensitive.
 */
class OperationLogMasker
{
    public const MASK = '***';

    /** Exact field names (lowercase). */
    private const EXACT = [
        'password',
        'password_confirmation',
    ];

    /** @var array<string, list<string>> owner => exact field names a feature asked to be masked */
    private static array $declared = [];

    /**
     * A feature declares the field names of its own that hold a secret but match no generic pattern below. Call it from the
     * provider's register(): a log line may be written before any provider boots.
     *
     * @param list<string> $fields
     */
    public static function maskFields(string $owner, array $fields): void
    {
        self::$declared[$owner] = array_values(array_map('strtolower', $fields));
    }

    /** Substring fragments (lowercase). */
    private const CONTAINS = [
        'secret',
        'token',
        'api_key',
        'apikey',
        'private_key',
        // firebase_service_account_json carries a full service-account
        // private key.
        'service_account',
    ];

    /** Suffixes (lowercase). */
    private const SUFFIX = [
        '_password',
        '_key',
    ];

    /**
     * Recursively mask sensitive fields. A matching key has its whole value
     * replaced by MASK (including array values); non-matching array values
     * are recursed into.
     */
    public static function mask(array $input): array
    {
        foreach ($input as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $input[$key] = self::MASK;
            } elseif (is_array($value)) {
                $input[$key] = self::mask($value);
            }
        }

        return $input;
    }

    public static function isSensitive(string $field): bool
    {
        $field = strtolower($field);

        if (in_array($field, self::EXACT, true) || in_array($field, array_merge([], ...array_values(self::$declared)), true)) {
            return true;
        }

        foreach (self::CONTAINS as $fragment) {
            if (str_contains($field, $fragment)) {
                return true;
            }
        }

        foreach (self::SUFFIX as $suffix) {
            if (str_ends_with($field, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
