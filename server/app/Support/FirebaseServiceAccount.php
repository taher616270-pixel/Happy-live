<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * The Firebase service account a white-label client pastes into the admin
 * panel (settings.firebase_service_account_json) - how it is validated, how it
 * is stored and how it is read back.
 *
 * Stored encrypted (Crypt, the app's APP_KEY). Rows saved before encryption
 * existed hold the plain JSON; they are still read as-is and become encrypted
 * the next time an admin saves the page. No data migration runs on clients.
 */
final class FirebaseServiceAccount
{
    public const SETTING_KEY = 'firebase_service_account_json';

    private const REQUIRED_FIELDS = ['project_id', 'client_email', 'private_key'];

    /**
     * Validate a pasted JSON. Returns the decoded account, or a message saying
     * exactly what is wrong - never the pasted content itself.
     *
     * @return array<string, mixed>|string
     */
    public static function validate(string $input): array|string
    {
        $decoded = json_decode(trim($input), true);
        if (!is_array($decoded)) {
            return __('The service account is not valid JSON.');
        }

        if (($decoded['type'] ?? null) !== 'service_account') {
            return __('This JSON is not a service account (its "type" must be "service_account"). Download it from Firebase console > Project settings > Service accounts > Generate new private key.');
        }

        $missing = array_values(array_filter(
            self::REQUIRED_FIELDS,
            static fn (string $field): bool => !is_string($decoded[$field] ?? null) || trim($decoded[$field]) === ''
        ));
        if ($missing !== []) {
            return __('The service account is missing: :fields.', ['fields' => implode(', ', $missing)]);
        }

        if (!str_contains($decoded['private_key'], 'PRIVATE KEY')) {
            return __('The service account private_key is not a PEM private key.');
        }

        return $decoded;
    }

    /** @param array<string, mixed> $account */
    public static function encryptForStorage(array $account): string
    {
        return Crypt::encryptString(json_encode($account, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Decode a stored value: an encrypted payload, a legacy plaintext JSON row,
     * or an already-decoded array. Null when empty or unreadable.
     *
     * @return array<string, mixed>|null
     */
    public static function fromStored(mixed $stored): ?array
    {
        if (is_array($stored)) {
            return $stored === [] ? null : $stored;
        }
        if (!is_string($stored) || trim($stored) === '') {
            return null;
        }

        $json = $stored;
        if (!str_starts_with(ltrim($stored), '{')) {
            try {
                $json = Crypt::decryptString($stored);
            } catch (DecryptException) {
                Log::error('FCM: the stored firebase_service_account_json cannot be decrypted (APP_KEY changed?). Re-paste the service account in the admin notification settings.');

                return null;
            }
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) && $decoded !== [] ? $decoded : null;
    }

    /**
     * What the panel may show about a credential: never the key material.
     *
     * @param array<string, mixed>|string|null $credentials array or file path
     * @return array{project_id: ?string, client_email: ?string, source: string}|null
     */
    public static function summary(array|string|null $credentials, string $source): ?array
    {
        if (is_string($credentials)) {
            $credentials = is_file($credentials) ? json_decode((string) file_get_contents($credentials), true) : null;
        }
        if (!is_array($credentials)) {
            return null;
        }

        return [
            'project_id' => is_string($credentials['project_id'] ?? null) ? $credentials['project_id'] : null,
            'client_email' => is_string($credentials['client_email'] ?? null) ? $credentials['client_email'] : null,
            'source' => $source,
        ];
    }
}
