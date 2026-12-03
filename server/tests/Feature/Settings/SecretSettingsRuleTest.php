<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Support\SecretSettingsRule;
use App\Support\SettingsGuard;
use Tests\TestCase;

/**
 * One rule class, the key names as its parameter: a feature registers it for its own secrets
 * instead of keeping a copy of the same class. The four blank spellings never wipe a stored secret; a real value passes; other keys are untouched.
 */
class SecretSettingsRuleTest extends TestCase
{
    private const SECRETS = ['feat.engine.server_secret', 'feat.engine.app_key'];

    private function rule(): SecretSettingsRule
    {
        return new SecretSettingsRule(self::SECRETS);
    }

    protected function tearDown(): void
    {
        SettingsGuard::flush();
        parent::tearDown();
    }

    public function test_a_blank_write_means_unchanged_and_a_real_value_does_not(): void
    {
        foreach (self::SECRETS as $key) {
            foreach (['', '   ', null, SettingsGuard::SECRET_PLACEHOLDER, " \t "] as $blank) {
                $this->assertTrue($this->rule()->keepsStoredOnBlank($key, $blank), "{$key} blank " . var_export($blank, true));
            }
            $this->assertFalse($this->rule()->keepsStoredOnBlank($key, 'a-new-secret'), "{$key} real value");
        }
        $this->assertFalse($this->rule()->keepsStoredOnBlank('feat.engine.base_url', ''), 'a key that is not a secret is not kept on blank');
    }

    public function test_the_model_guard_restores_a_stored_secret_a_blank_write_would_wipe(): void
    {
        foreach (['', '  ', null, SettingsGuard::SECRET_PLACEHOLDER] as $blank) {
            $setting = $this->storedRow('feat.engine.server_secret', 'stored-secret');
            $setting->value = $blank;

            $this->rule()->saving($setting);

            $this->assertSame('stored-secret', $setting->value, 'blank ' . var_export($blank, true));
        }

        $real = $this->storedRow('feat.engine.server_secret', 'stored-secret');
        $real->value = 'rotated';
        $this->rule()->saving($real);
        $this->assertSame('rotated', $real->value, 'a real rotation is written');

        $plain = $this->storedRow('feat.engine.base_url', 'https://old.example');
        $plain->value = '';
        $this->rule()->saving($plain);
        $this->assertSame('', $plain->value, 'a key that is not a secret is left alone');
    }

    private function storedRow(string $key, string $value): Setting
    {
        $setting = new Setting();
        $setting->exists = true;
        $setting->setRawAttributes(['key' => $key, 'value' => $value], true);

        return $setting;
    }
}
