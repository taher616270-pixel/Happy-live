<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;

/**
 * What a FEATURE says about the settings table for its own secrets, with the key names as the only parameter: register
 * `SettingsGuard::register('<feature>', new SecretSettingsRule([<its secret setting keys>]))` from the provider instead of writing a rule class.
 *
 * The listed keys are the feature's: only its own settings page may write them (a generic settings writer strips them), and a blank, a
 * whitespace-only, a null or a placeholder write ("unchanged", what an untouched secret box posts) never wipes a stored value, whichever writer it
 * comes from. A rule that needs more than that (a switch to refuse, an alias to rename) is its own class implementing SettingsGuardRule.
 */
final class SecretSettingsRule implements SettingsGuardRule
{
    /** @var list<string> the secret keys, lower-cased */
    private array $secrets;

    /** @param list<string> $secretKeys the full setting keys, e.g. 'feature.stream.server_secret' */
    public function __construct(array $secretKeys)
    {
        $this->secrets = array_values(array_unique(array_map(fn (string $key) => mb_strtolower(trim($key)), $secretKeys)));
    }

    public function normalize(array $data): array
    {
        return $data;
    }

    public function refusal(array $data): ?string
    {
        return null;
    }

    public function activationRefusals(array $data): array
    {
        return [];
    }

    public function ownsKey(string $key): bool
    {
        return $this->isSecret($key);
    }

    public function keepsStoredOnBlank(string $key, mixed $value): bool
    {
        return $this->isSecret($key) && $this->isBlank($value);
    }

    public function saving(Setting $setting): void
    {
        if ($setting->exists && $this->isSecret((string) $setting->key) && $setting->isDirty('value') && $this->isBlank($setting->value)) {
            $setting->value = $setting->getOriginal('value');
        }
    }

    private function isSecret(string $key): bool
    {
        return in_array(mb_strtolower(trim($key)), $this->secrets, true);
    }

    private function isBlank(mixed $value): bool
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' || $value === SettingsGuard::SECRET_PLACEHOLDER;
    }
}
