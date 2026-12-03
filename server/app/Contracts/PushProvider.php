<?php

namespace App\Contracts;

/**
 * The push-notification company the app sends through (switchable, Firebase is the default, another company is an
 * add-on that registers itself in App\Services\Notifications\PushProviders). Everything that pushes - Notifier, the old
 * Common::send_firebase_notification callers, the admin push - goes through the one the panel selected.
 */
interface PushProvider
{
    /** the stable key the panel stores in `push_provider` ("firebase") */
    public function key(): string;

    /** the name the panel shows in the provider list */
    public function label(): string;

    /** true when this provider has what it needs to send (its credentials); an unconfigured provider is never asked to send */
    public function configured(): bool;

    /**
     * @param list<string> $tokens the device tokens
     * @param array<string,mixed> $data what the app receives with the notification
     * @param array<string,mixed> $options messageType, icon, user, action, type, id, notification_type (the old callers' extras; a provider may ignore what it cannot carry)
     * @return mixed what the provider answered (nothing the caller depends on)
     */
    public function send(array $tokens, string $title, string $body, array $data = [], array $options = []): mixed;

    /** the blade view of this provider's settings card in Settings > Third Party, or null when it has none */
    public function settingsView(): ?string;
}
