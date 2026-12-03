<?php

namespace App\Providers;

use App\Support\Secrets\SecretInventory;
use App\Support\Secrets\SecretVault;
use Illuminate\Support\ServiceProvider;

/**
 * A server that is not local or testing (production, staging ...) and writes secrets as envelopes (SECRETS_ENCRYPT_ON_WRITE) and has no SECRETS_KEY would fail on the first save and
 * could not open what it wrote: it does not start. Read from the environment only - the boot never touches the database.
 */
class SecretsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // a key that is not base64 of 32 bytes stops the server at the start, not at the first save
        foreach (array_filter(array_map('trim', array_merge([(string) config('secrets.key')], explode(',', (string) config('secrets.previous_keys'))))) as $key) {
            try {
                SecretVault::checkKey($key);
            } catch (\RuntimeException) {
                throw new \RuntimeException('SECRETS_KEY (or SECRETS_PREVIOUS_KEYS) must be base64 of 32 bytes: openssl rand -base64 32');
            }
        }

        // every environment but local and testing is a real server (staging too): the guards are for them
        $production = ! $this->app->environment('local', 'testing');

        if ($production && (bool) config('secrets.derive_from_app_key')) {
            throw new \RuntimeException('SECRETS_DERIVE_FROM_APP_KEY is for local and testing only: a production server has its own SECRETS_KEY.');
        }
        if ($production && (bool) config('secrets.encrypt_on_write') && trim((string) config('secrets.key')) === '') {
            throw new \RuntimeException('SECRETS_ENCRYPT_ON_WRITE is on and SECRETS_KEY is not set: set the key (openssl rand -base64 32) before turning the encryption on.');
        }
        // the vault encrypts only what a feature.json declares: with a secret of the inventory undeclared the encryption would leave it in the clear
        if ($production && (bool) config('secrets.encrypt_on_write') && ($undeclared = SecretInventory::undeclaredCached()) !== []) {
            throw new \RuntimeException('SECRETS_ENCRYPT_ON_WRITE is on and these secrets are not declared in slots.data.secrets of their feature.json: ' . implode(', ', array_keys($undeclared)));
        }
    }
}
