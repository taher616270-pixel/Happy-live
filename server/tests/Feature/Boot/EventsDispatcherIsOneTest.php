<?php

declare(strict_types=1);

namespace Tests\Feature\Boot;

use App\Services\OctaneBroadcasterService;
use App\Services\OctaneEventDispatcher;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Tests\TestCase;

/**
 * Under Octane the base replaces the framework's event dispatcher. A feature's provider that listens (Event::listen / app('events'))
 * in its register(), before any later provider, must be heard by event() and Event::dispatch alike: there is one dispatcher from the
 * first provider on. The app is built here as the entry points build it (bootstrap/app.php), with the probe provider registered first.
 */
final class EventsDispatcherIsOneTest extends TestCase
{
    private Application $probeApp;

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        \Illuminate\Container\Container::setInstance($this->app);
        EventsProbeProvider::$heard = [];
        parent::tearDown();
    }

    public function test_a_listener_a_provider_registers_early_is_heard_by_event_and_the_facade(): void
    {
        if (! OctaneBroadcasterService::isOctane()) {
            $this->markTestSkipped('The Octane dispatcher is not in play without laravel/octane.');
        }

        $this->probeApp = require base_path('bootstrap/app.php');
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->probeApp);
        $this->probeApp->register(EventsProbeProvider::class);
        $this->probeApp->make(Kernel::class)->bootstrap();

        $this->assertInstanceOf(OctaneEventDispatcher::class, $this->probeApp['events']);
        $this->assertSame($this->probeApp['events'], Event::getFacadeRoot(), 'the facade holds the one dispatcher');

        event(new EventsProbe('by-helper'));
        Event::dispatch(new EventsProbe('by-facade'));
        $this->probeApp['events']->dispatch(new EventsProbe('by-container'));

        $this->assertSame(['by-helper', 'by-facade', 'by-container'], EventsProbeProvider::$heard);
    }
}

final class EventsProbe
{
    public function __construct(public string $via)
    {
    }
}

final class EventsProbeProvider extends ServiceProvider
{
    /** @var string[] */
    public static array $heard = [];

    public function register(): void
    {
        Event::listen(EventsProbe::class, function (EventsProbe $e): void {
            self::$heard[] = $e->via;
        });
    }
}
