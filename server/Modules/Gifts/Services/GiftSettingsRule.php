<?php

namespace Modules\Gifts\Services;

use App\Models\Setting;
use Modules\Gifts\Support\GiftComboSettings;
use App\Support\SettingsGuardRule;

/**
 * PORT-P9 - what the gifts feature says about the settings table: the gift-combo durations posted from the generic settings
 * page are bounded before anything is written (they are shipped to every phone and turned into a Duration there).
 * The bounds themselves stay in GiftComboSettings; this is only the shape the base asks for. The gifts provider registers it:
 * SettingsGuard::register('gifts', new GiftSettingsRule()).
 *
 * The combo keys live on the generic settings page, so the feature does not own them (ownsKey false): any settings writer
 * may still write them, and only the bounds above apply.
 */
final class GiftSettingsRule implements SettingsGuardRule
{
    public function normalize(array $data): array
    {
        return $data;
    }

    public function refusal(array $data): ?string
    {
        return GiftComboSettings::rejectionMessage($data);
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
