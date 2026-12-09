<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Guard: ?name= must never choose which method runs.
 *
 * Why this exists (2026-09-15)
 * ----------------------------
 * Seven report controllers built their grid with `$this->{request('name')}()`.
 * Five had no check at all, and two used `method_exists($this, $name)`, which
 * is not an allowlist -- it says yes to every inherited method too. Measured
 * against Modules\AgencyApp\Http\Controllers\Admin\V2\TargetEarningsController, that reached:
 *
 *   ?name=response        -> MainController::response()   (returned a Toastr)
 *   ?name=title           -> AdminController::title()     (returned a string)
 *   ?name=getMiddleware   -> MainController::getMiddleware()
 *   ?name=store           -> HasResourceActions::store()
 *   ?name=grid            -> itself, forever
 *
 * Two of those are the reason for this file:
 *
 *   - `grid` recurses into itself with no base case. Reproduced at a 64M limit:
 *     "Allowed memory size of 67108864 bytes exhausted in HeaderBag.php:71".
 *     Every request burns the whole memory_limit; under Octane that is a dead
 *     worker, which this platform is already sensitive to.
 *
 *   - `store` runs $this->form()->store(). EnforceResourcePermission binds its
 *     'create-' check to the ROUTE action (ACTION_PERMISSIONS), so calling
 *     store() from inside index() never meets that gate. It only fatals today
 *     because these controllers happen not to declare form(). That is an
 *     accident of layout, not a control.
 *
 * Case and encoding both matter here. PHP method names are case-insensitive, so
 * `?name=USERS` really did dispatch users(); and Laravel percent-decodes query
 * input before any of this code sees it, so `?name=%67rid` arrives as `grid`.
 * We have a logged precedent of an encoded character walking past every guard,
 * so both directions are asserted: an encoded spelling of a legitimate name
 * must still pass, and an encoded spelling of a blocked name must still fail.
 *
 * A legitimate name is asserted to *not* raise 404. It will usually raise
 * something else (no authenticated admin, no database) and that is the proof we
 * want: the guard let it through.
 */
// the report tabs are the events feature's (EventReportTabs); the per-event skips below name their module through a variable, which the groups
// ratchet cannot read: the group says what the file needs (Gamal 11-21)
#[\PHPUnit\Framework\Attributes\Group('needs:Events')]
class AdamGridNameDispatchAllowlistTest extends TestCase
{
    /**
     * Every name the admin UI actually links to, per controller. Sourced from
     * resources/views/admin/grid/common/*.blade.php and the tab strips the
     * controllers render themselves -- not from the defaults alone, because a
     * legitimate name left out of a list is a broken screen in production.
     */
    private const CONTROLLERS = [
        \Modules\AgencyApp\Http\Controllers\Admin\V2\TargetEarningsController::class  => ['users', 'agencies'],
        \Modules\Invitation\Admin\Controllers\ParentUsersController::class  => ['parents', 'users', 'operations'],
        \Modules\AgencyApp\Http\Controllers\Admin\AgencyWalletController::class => ['users', 'agencies'],
        \Modules\AgencyApp\Http\Controllers\Admin\ReportController::class       => ['users', 'agencies', 'agencies_manger', 'bd'],
        \Modules\Wallet\Admin\Controllers\CoinReportController::class   => ['lucky_gift', 'games'],
        \Modules\CP\Http\Controllers\web\CpReportRelationController::class => ['relations'],
        // event_period left with its add-on (9f44c2e9b1, 11-07); each tab is registered by its own event feature (EventReportTabs)
        \Modules\Events\Http\Controllers\web\EventReportController::class  => ['weekly_star', 'pk_event', 'charges_reports'],
    ];

    /**
     * Event report tab => the feature that registers it (EventReportTabs::register in that module's provider).
     * An installed feature must have its tab registered.
     */
    private const TAB_OWNERS = [
        'weekly_star'     => 'EventWeeklyStar',
        'pk_event'        => 'EventPk',
        'charges_reports' => 'EventChargeKing',
        'game_welfare_report' => 'EventGameWelfare',
    ];

    /**
     * Documented reasons a tab may be missing. Absence is excused by the owner feature not being installed
     * (Module::isEnabled), never by the tab's name: where EventPk IS installed it registers pk_event and is checked like the others.
     *
     * - EventPk: a deferred feature (owner 11-20: the deferred features are left alone), off on the server that has not bought it.
     * - event_period: not in TAB_OWNERS on purpose; the add-on was retired by migration 2026_11_07_100000_retire_the_event_period_add_on,
     *   so no feature registers it and no link points at it.
     */
    private const DEFERRED_FEATURES = ['EventPk' => 'owner 11-20: the deferred features are left alone'];

    /**
     * Inherited methods every one of these controllers exposed. `grid` is the
     * memory-exhaustion one and `store` is the permission-bypass one.
     */
    private const INHERITED = ['grid', 'store', 'response', 'title', 'getMiddleware'];

    private static $app;

    public static function setUpBeforeClass(): void
    {
        self::$app = require __DIR__ . '/../../../../../bootstrap/app.php';
        self::$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    }

    /**
     * A booted Application in a static property outlives the class: PHPUnit
     * keeps the test class loaded for the whole run, so without this the
     * ~6MB this boot holds is carried by every one of the 1500 tests that
     * follow. Measured 2026-09-15 while tracking the 512MB ceiling the
     * one-process Regression run hits at test 766.
     */
    public static function tearDownAfterClass(): void
    {
        self::$app?->flush();
        self::$app = null;
    }

    public static function acceptedProvider(): array
    {
        $cases = [];

        foreach (self::CONTROLLERS as $class => $names) {
            foreach ($names as $name) {
                $cases[self::short($class) . ' accepts ' . $name] = [$class, 'name=' . $name];
            }

            // A legitimate name whose first character is percent-encoded.
            // Laravel decodes before dispatch, so this must still be accepted:
            // the comparison has to run on the decoded value. Tightening it to
            // compare raw input instead would break real links.
            $first = $names[0];
            $cases[self::short($class) . ' accepts encoded ' . $first] =
                [$class, 'name=%' . strtoupper(dechex(ord($first[0]))) . substr($first, 1)];
        }

        return $cases;
    }

    public static function rejectedProvider(): array
    {
        $cases = [];

        foreach (self::CONTROLLERS as $class => $names) {
            $label = self::short($class);
            $first = $names[0];

            foreach (self::INHERITED as $method) {
                $cases["{$label} rejects inherited {$method}"] = [$class, 'name=' . $method];
            }

            // Plain off-list name.
            $cases["{$label} rejects unknown name"] = [$class, 'name=definitelyNotAGrid'];

            // PHP resolves method names case-insensitively, so this reached the
            // real method before the allowlist existed.
            $cases["{$label} rejects uppercased {$first}"] = [$class, 'name=' . strtoupper($first)];

            // Percent-encoded spelling of a blocked name: 'grid' as %67rid and
            // 'store' as %73tore. Laravel decodes them, so the check must run on
            // the decoded value and must be an exact match, not a substring test.
            $cases["{$label} rejects encoded grid"] = [$class, 'name=%67rid'];
            $cases["{$label} rejects encoded store"] = [$class, 'name=%73tore'];

            // Array input: dispatching on an array is a fatal, not a 404, unless
            // the guard rejects non-strings before it dispatches.
            $cases["{$label} rejects array name"] = [$class, 'name[]=' . $first];

            // A prefix of a legitimate name must not satisfy a loose check.
            $cases["{$label} rejects prefix of {$first}"] = [$class, 'name=' . substr($first, 0, 3)];
        }

        return $cases;
    }

    /** Each events report tab and the event feature that registers it (EventReportTabs::register in its provider). */
    private const EVENT_TABS = ['EventWeeklyStar' => 'weekly_star', 'EventPk' => 'pk_event', 'EventChargeKing' => 'charges_reports'];

    /**
     * The other half of the skip below (Hind 11-20): a tab is skipped only where its feature is not installed, so where it IS installed the
     * tab must be registered - otherwise a feature that stopped registering its tab would hide behind the skip.
     */
    public function test_an_installed_event_feature_registers_its_report_tab(): void
    {
        $modules = self::$app['modules'];
        $installed = 0;
        foreach (self::EVENT_TABS as $module => $tab) {
            if (! ($modules->has($module) && $modules->isEnabled($module))) {
                continue;
            }
            $installed++;
            $this->assertContains($tab, \Modules\Events\Support\EventReportTabs::names(), "{$module} is installed but its report tab {$tab} is not registered");
        }
        if ($installed === 0) {
            $this->markTestSkipped('no event feature is installed here: no tab to look for');
        }
    }

    /**
     * @dataProvider acceptedProvider
     */
    public function test_a_listed_name_is_dispatched($class, string $query): void
    {
        // the events' report tabs are the registry's (EventReportTabs): a tab exists only while its event feature is installed
        // (EventPk is off on a server that never bought it), so an absent one has no link to break
        if ($class === \Modules\Events\Http\Controllers\web\EventReportController::class) {
            parse_str($query, $q);
            $name = rawurldecode((string) ($q['name'] ?? ''));
            $this->assertArrayHasKey($name, self::TAB_OWNERS, "the {$name} report tab is linked by the UI but has no owner feature in TAB_OWNERS");
            $owner = self::TAB_OWNERS[$name];
            if (! \Nwidart\Modules\Facades\Module::isEnabled($owner)) {
                $this->markTestSkipped("the {$name} report tab is not registered: {$owner} is not installed here" . (self::DEFERRED_FEATURES[$owner] ?? false ? ' (' . self::DEFERRED_FEATURES[$owner] . ')' : ''));
            }
            $this->assertContains($name, \Modules\Events\Support\EventReportTabs::names(), "{$owner} is installed but its '{$name}' report tab is not registered: the tab is gone from the panel");
        }

        try {
            $this->invokeGrid($class, $query);
        } catch (NotFoundHttpException $e) {
            $this->fail(
                "{$class} refused a name its own UI links to (?{$query}). "
                . 'The allowlist is too narrow and this admin screen is broken.'
            );
        } catch (\Throwable $e) {
            // Reached the grid builder and failed further in (no admin session,
            // no database). That is the pass: the guard let it through.
        }

        $this->assertTrue(true);
    }

    public function test_every_installed_event_feature_registers_its_report_tab(): void
    {
        $names = \Modules\Events\Support\EventReportTabs::names();

        foreach (self::TAB_OWNERS as $tab => $module) {
            if (! \Nwidart\Modules\Facades\Module::isEnabled($module)) {
                continue;
            }
            $this->assertContains($tab, $names, "{$module} is installed but its '{$tab}' report tab is not registered: the tab is gone from the panel");
        }
    }

    public function test_every_declared_event_tab_is_known_to_this_guard(): void
    {
        // every module source except Tests/, wherever it lives (Providers/Sub/, a helper class, any file name), either quote style, a break after the bracket
        $root = realpath(__DIR__ . '/../../../../../Modules');
        $seen = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/')) {
                continue;
            }
            $seen++;
            if (preg_match_all('/EventReportTabs::register\(\s*[\'"]([a-z0-9_]+)[\'"]/', file_get_contents($path), $m)) {
                foreach ($m[1] as $tab) {
                    $this->assertArrayHasKey($tab, self::TAB_OWNERS, "{$path} declares the '{$tab}' report tab: add it to TAB_OWNERS");
                }
            }
        }

        $this->assertGreaterThan(500, $seen, 'the scan walked the modules');
    }

    /**
     * @dataProvider rejectedProvider
     */
    public function test_an_unlisted_name_is_refused($class, string $query): void
    {
        try {
            $this->invokeGrid($class, $query);
        } catch (NotFoundHttpException $e) {
            $this->assertSame(404, $e->getStatusCode());

            return;
        } catch (\Throwable $e) {
            $this->fail(
                "{$class} dispatched on ?{$query} instead of refusing it: "
                . get_class($e) . ' -- ' . $e->getMessage()
            );
        }

        $this->fail("{$class} returned a grid for ?{$query}; it must 404.");
    }

    private function invokeGrid($class, string $query)
    {
        $request = Request::create('/admin/report?' . $query, 'GET');

        self::$app->instance('request', $request);
        Facade::clearResolvedInstance('request');

        $grid = new ReflectionMethod($class, 'grid');
        $grid->setAccessible(true);

        return $grid->invoke(new $class());
    }

    private static function short($class): string
    {
        return substr($class, strrpos($class, '\\') + 1);
    }
}
