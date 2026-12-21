<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use App\Models\Setting;
use App\Support\SettingsGuardRule;

/**
 * Refuses the fields of the provider's card in the generic settings saver, so the provider key is never stored as a
 * plain settings row. The card posts to its own screen (game-provider-setting).
 */
final class ProviderFormRule implements SettingsGuardRule
{
    /** The fields only the provider's card posts. */
    private const CARD_FIELDS = ['provider_code', 'provider_name', 'app_key', 'studio_addresses'];

    public function normalize(array $data): array
    {
        return $data;
    }

    public function refusal(array $data): ?string
    {
        $posted = array_values(array_intersect(self::CARD_FIELDS, array_map('strtolower', array_map('strval', array_keys($data)))));

        return $posted === [] ? null : __('protected_settings_not_saved_here', ['keys' => implode(', ', $posted)]);
    }

    public function activationRefusals(array $data): array
    {
        return [];
    }

    public function ownsKey(string $key): bool
    {
        return false;
    }

    public function keepsStoredOnBlank(string $key, mixed $value): bool
    {
        return false;
    }

    public function saving(Setting $setting): void
    {
    }
}
