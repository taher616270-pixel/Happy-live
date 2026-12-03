<?php

namespace App\Services\Notifications;

use App\Contracts\PushProvider;
use App\Services\SettingsService;

/**
 * The push providers of this install and the one the panel selected (setting `push_provider`, default Firebase). An add-on that brings
 * another company registers it from its service provider: PushProviders::register(new TheirProvider). A selected provider that is not
 * installed (the add-on was removed) falls back to Firebase: pushes keep flowing and nothing throws.
 */
final class PushProviders
{
    public const SETTING = 'push_provider';

    /** @var array<string, PushProvider> */
    private array $providers = [];

    public function __construct()
    {
        $this->register(new FirebasePushProvider());
    }

    public function register(PushProvider $provider): void
    {
        $this->providers[$provider->key()] = $provider;
    }

    /** @return array<string, PushProvider> */
    public function all(): array
    {
        return $this->providers;
    }

    public function find(string $key): ?PushProvider
    {
        return $this->providers[$key] ?? null;
    }

    public function selectedKey(): string
    {
        $key = trim((string) (SettingsService::getSettingValue(self::SETTING) ?? ''));

        return isset($this->providers[$key]) ? $key : FirebasePushProvider::KEY;
    }

    public function active(): PushProvider
    {
        return $this->providers[$this->selectedKey()];
    }

    /** the old door's arguments, forwarded to the selected provider */
    public function send(array $tokens, string $title, string $body, array $data = [], array $options = []): mixed
    {
        return $this->active()->send($tokens, $title, $body, $data, $options);
    }
}
