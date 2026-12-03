<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Models\Setting;
use App\Support\SettingsGuard;
use App\Support\SettingsGuardRule;

/**
 * What the voice rooms say about the settings table: the three engine secrets (`voice_rooms.utd_stream.app_key|server_secret|callback_secret`)
 * are theirs. Only the Room Settings page writes them (a generic settings writer strips them), and a blank or placeholder write never
 * wipes a stored one, whichever writer it comes from. The rooms' provider registers it: SettingsGuard::register('voice_rooms_engine', ...).
 */
final class EngineSettingsRule implements SettingsGuardRule
{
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
        $key = mb_strtolower(trim($key));

        foreach (StreamSettings::SECRETS as $secret) {
            if ($key === StreamSettings::settingKey($secret)) {
                return true;
            }
        }

        return false;
    }

    private function isBlank(mixed $value): bool
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' || $value === SettingsGuard::SECRET_PLACEHOLDER;
    }
}
