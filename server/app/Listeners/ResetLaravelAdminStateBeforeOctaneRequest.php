<?php

namespace App\Listeners;

use Closure;
use Encore\Admin\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Encore\Admin\Grid\Column;
use Laravel\Octane\Events\RequestReceived;
use WeakMap;

/**
 * laravel-admin keeps everything a page
 * registers (Admin::script/js/css/html/headerJs/style/deferredScript) in
 * `public static` arrays. Under Octane a static outlives the request, so every
 * page appended its scripts to the next page's HTML: +3 KB per request on
 * /admin/some-grid, +325 KB once /admin/users had been served on the
 * same worker, until the worker recycled at max_requests.
 *
 * app/Admin/bootstrap.php re-registers the panel's own assets on every request
 * (Encore\Admin\Middleware\Bootstrap calls Admin::bootstrap() each time), so
 * the right per-request state is "whatever existed before the first request",
 * not "empty": service providers and extensions may add assets while the worker
 * boots, and wiping those would drop them from every page.
 *
 * BASELINE: captured on the first RequestReceived a worker sees (state is then
 * exactly the post-boot state), restored on every one after it. Keyed by the
 * Admin instance's WeakMap slot so a fresh test application never inherits a
 * previous test's baseline.
 */
class ResetLaravelAdminStateBeforeOctaneRequest
{
    /** @var list<string> */
    private const ASSET_STATICS = [
        'script', 'deferredScript', 'style', 'css', 'js', 'html', 'headerJs',
    ];

    private static ?WeakMap $baselines = null;

    public function handle(RequestReceived $event): void
    {
        // $event->app is the worker's long-lived application; $event->sandbox
        // is a fresh clone per request and would never hit the same slot twice.
        self::reset($event->app);
    }

    public static function reset(object $workerApp): void
    {
        self::forgetColumnAttributes();
        self::$baselines ??= new WeakMap();

        if (! isset(self::$baselines[$workerApp])) {
            self::$baselines[$workerApp] = self::capture();

            return;
        }

        foreach (self::$baselines[$workerApp] as $property => $value) {
            Admin::$$property = $value;
        }

        self::forgetNavbar();
    }

    /**
     * Grid\Column keeps the attributes a column asked for (->width(50), ->style(), ->setAttributes) in protected statics keyed by the
     * column's NAME, and never empties them: after the item categories' page, every later grid of the worker rendered its "id" column
     * with the same 50px width and break-word style.
     */
    private static function forgetColumnAttributes(): void
    {
        Closure::bind(function (): void {
            static::$htmlAttributes = [];
            static::$rowAttributes = [];
        }, null, Column::class)();
    }

    /**
     * Octane clears resolved facades per request, so the Admin instance (and its
     * navbar) is normally already new. Anything that keeps one instance alive
     * across requests would otherwise stack another LanguageMenu on it each time
     * app/Admin/bootstrap.php runs.
     */
    private static function forgetNavbar(): void
    {
        $admin = AdminFacade::getFacadeRoot();

        Closure::bind(function (): void {
            $this->navbar = null;
        }, $admin, Admin::class)();
    }

    /** @return array<string, array> */
    private static function capture(): array
    {
        $state = [];

        foreach (self::ASSET_STATICS as $property) {
            $state[$property] = Admin::$$property;
        }

        return $state;
    }
}
