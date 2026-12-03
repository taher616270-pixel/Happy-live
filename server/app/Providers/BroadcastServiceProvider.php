<?php

namespace App\Providers;

use App\Services\RealtimeGate;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\ServiceProvider;

class BroadcastServiceProvider extends ServiceProvider
{
    /**
     * The "pusher" driver is built from the stored credentials (RealtimeGate), not from config alone: the keys are the panel's
     * Third Party Settings > Pusher tab, read when the driver is first used, so a host with no env values still broadcasts.
     *
     * @return void
     */
    public function register()
    {
        $this->app->afterResolving(BroadcastManager::class, function (BroadcastManager $manager) {
            $manager->extend('pusher', function ($app, $config) {
                $client = RealtimeGate::client();
                if ($client === null) {
                    // no keys yet (a fresh install): publishing is a quiet no-op, the server boots and answers as usual
                    return new NullBroadcaster();
                }

                return new PusherBroadcaster($client);
            });
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Pusher is the ONLY realtime transport (with no keys stored its driver is the inert null one). Force it for any other default (a missing or stale BROADCAST_DRIVER would
        // otherwise throw "connection not defined" at boot, or silently drop realtime via the inert null/log driver). The ONLY
        // value left untouched is an intentional inert null/log in console/tests, so artisan commands and the test suite never
        // publish to a live transport.
        $default = config('broadcasting.default');
        $keepInertInConsole = $this->app->runningInConsole()
            && in_array($default, ['null', 'log', '', null], true);

        if ($default !== 'pusher' && ! $keepInertInConsole) {
            config(['broadcasting.default' => 'pusher']);
        }

        // The endpoint is routes/api.php: POST /api/broadcasting/auth (a private channel, answered only to its own, not banned, user).
        require base_path('routes/channels.php');
    }
}
