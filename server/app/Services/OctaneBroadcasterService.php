<?php

namespace App\Services;

use Illuminate\Broadcasting\BroadcastManager;

/**
 * Octane broadcaster helper.
 *
 * The Pusher driver is built from the stored credentials (RealtimeGate) and the manager keeps the built driver for the life of the
 * worker, so a worker would keep broadcasting with keys an admin has since changed. Before a broadcast event the driver is
 * dropped (OctaneEventDispatcher), and the next use builds it again from the current settings.
 */
class OctaneBroadcasterService
{
    /** Drop the cached Pusher driver so the next broadcast builds it from the current credentials. */
    public static function rebuildBroadcaster(): void
    {
        $manager = app(BroadcastManager::class);

        // the private-channel authorizers (Broadcast::channel) live on the driver instance: carry them to the rebuilt one
        $held = (fn () => $this->drivers['pusher'] ?? null)->call($manager);
        $carry = $held === null ? null : (fn () => [$this->channels, $this->channelOptions])->call($held);

        $manager->purge('pusher');

        if ($carry !== null) {
            (function () use ($carry) {
                [$this->channels, $this->channelOptions] = $carry;
            })->call($manager->driver('pusher'));
        }
    }

    /**
     * Check if running in Octane environment.
     */
    public static function isOctane(): bool
    {
        try {
            if (method_exists(app(), 'runningInOctane')) {
                return app()->runningInOctane();
            }

            return class_exists('Laravel\Octane\Octane');
        } catch (\Exception $e) {
            return false;
        }
    }
}
