<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Support\Secrets\SecretKeys;
use App\Support\Secrets\SecretVault;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    public $table = 'settings';

    protected $guarded = [];

    /** firstOrCreate / updateOrCreate name the key before any row exists to check: see SettingBuilder */
    public function newEloquentBuilder($query)
    {
        return new \App\Models\Builders\SettingBuilder($query);
    }

    /**
     * Central choke-point for the guarded keys (kill switches). Every write to the
     * settings table flows through this model (updateOrCreate / firstOrCreate /
     * save), so blocking a protected-key save here shuts down EVERY generic
     * settings writer at once — present or future — with no per-controller
     * patching. The dedicated guarded writers open the gate via
     * Common::withGuardedKeyWrite().
     *
     * The key is normalized (trim + lowercase) before comparison so a smuggled
     * variant like " Some_Flag_Key " cannot slip past a case/whitespace-
     * insensitive column collation.
     */
    protected static function booted(): void
    {
        static::saving(function (Setting $setting): void {
            if (! $setting->exists || $setting->isDirty('key')) {
                \App\Support\SettingsGuard::assertValidKey((string) $setting->key);
            }

            $normalized = strtolower((string) $setting->key);

            if (
                in_array($normalized, \App\Services\Settings\SensitiveKeyGuard::protectedKeys(), true)
                && !\App\Services\Settings\SensitiveKeyGuard::$guardedKeyWriteAllowed
            ) {
                throw new \RuntimeException(
                    'Protected key write blocked outside sanctioned path: ' . $setting->key
                );
            }

            \App\Support\SettingsGuard::saving($setting);

            // the LAST step: the guards above judged the clear text (a test key on production, a blank write that keeps the stored secret)
            $setting->sealSecret();
        });
    }

    /**
     * The LAST step of saving, after the guards have judged the clear text. For a secret key:
     *  - a value the guards put back (a blank write keeps the stored secret) is the stored envelope again, never its clear text: switching the flag
     *    off does not turn a sealed secret into plain text;
     *  - a value that starts with the envelope prefix is an envelope only if it opens for THIS key; otherwise it is text somebody typed:
     *    sealed as text when the encryption is on, refused when it is off;
     *  - with SECRETS_ENCRYPT_ON_WRITE on, a clear value becomes an envelope (blank, the untouched-box placeholder and an envelope are left alone).
     */
    public function sealSecret(): void
    {
        $key = (string) ($this->attributes['key'] ?? '');
        if (! SecretKeys::isSecret($key) || ! $this->isDirty('value')) {
            return;
        }

        $value = $this->attributes['value'] ?? null;
        $stored = $this->exists ? $this->getRawOriginal('value') : null;

        if (is_string($stored) && SecretVault::isEnvelope($stored) && is_string($value) && ! SecretVault::isEnvelope($value)) {
            $open = SecretVault::decrypt($key, $stored);
            if ($open !== null && hash_equals($open, $value)) {
                $this->attributes['value'] = $stored;

                return;
            }
        }

        if (SecretVault::isEnvelope($value)) {
            if ($value === $stored || SecretVault::decrypt($key, $value) !== null) {
                return;
            }
            if (! config('secrets.encrypt_on_write')) {
                throw new \InvalidArgumentException('A secret value cannot start with ' . SecretVault::PREFIX . ': it would be taken for an envelope.');
            }
            $this->attributes['value'] = SecretVault::encrypt($key, $value);

            return;
        }

        if (config('secrets.encrypt_on_write') && SecretVault::needsEncrypting($value)) {
            $this->attributes['value'] = SecretVault::encrypt($key, $value);
        }
    }

    /**
     * What the code reads: the secret, whether the row holds it as an envelope or (phase 1) as plain text. An envelope that does not open
     * is null, never the ciphertext; one read without its row's key is null too. getOriginal('value') comes through here as well.
     */
    public function getValueAttribute($value)
    {
        return SecretVault::reveal($this->attributes['key'] ?? null, $value);
    }
}
