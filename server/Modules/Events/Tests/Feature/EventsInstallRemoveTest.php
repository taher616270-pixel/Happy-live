<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Events\Tests\Support\EventsEmptyServerTestCase;

/**
 * Half one of the install/remove trial (the other half: EventsRemoveAndReinstallTest; the shared scratch server: EventsEmptyServerTestCase).
 * Each half stays under the three-minute ceiling of one test file.
 *
 * On a server that never had the events, through the REAL commands:
 *
 *   feature:install charge_king   plans and installs events + charge_king (an add-on brings what it sits on), every
 *                                 switch CLOSED, the tables, the panel rows, the routes of exactly those
 *   feature:install weekly_star   adds one more add-on: its API, its admin screens and its public page
 *   feature:install pk_event      only where the first-party catalogue names it
 *   an install is EMPTY           the rules pages are the only rows it plants
 */
final class EventsInstallRemoveTest extends EventsEmptyServerTestCase
{
    public function test_install_the_events_and_their_add_ons_on_a_server_that_never_had_them(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('ev');

        // ---- the server really is empty of the events
        $this->assertSame(array_fill_keys($this->allTables(), false), $this->tables($this->allTables()));
        $before = $this->footprint();
        $this->assertSame(['permissions' => 0, 'menu' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0], $before);
        $this->assertSame(array_fill_keys(array_keys(self::MARK), 0), $this->routes(), 'the modules are off: none of their routes exists');

        // ---- plan: reads, writes nothing, brings what the add-on sits on (in this order)
        [$code, $out] = $this->runArtisan(['feature:install', 'charge_king']);
        $this->assertSame(0, $code, $out);
        $this->assertGreaterThanOrEqual(2, substr_count($out, 'will be created CLOSED'), $out);
        $this->assertLessThan(strpos($out, 'install  charge_king'), strpos($out, 'install  events'), 'events first');
        $this->assertSame($before, $this->footprint(), 'a dry-run creates nothing');

        // ---- install the king: events + the king (the charge tiers are the king's own)
        [$code, $out] = $this->runArtisan(['feature:install', 'charge_king', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        foreach (['events', 'charge_king'] as $slug) {
            $this->assertSame(array_fill_keys(self::TABLES[$slug], true), $this->tables(self::TABLES[$slug]), "{$slug}: its tables exist");
            $this->assertTrue($this->moduleOn(self::SLUG_MODULE[$slug]), $slug);
            $this->assertSame(0, $this->switchOf($slug), "{$slug}: installed CLOSED");
            $this->assertSame(1, (int) $c->table('app_features')->where('slug', $slug)->count());
        }
        $this->assertSame(array_fill_keys(self::TABLES['pk_event'], false), $this->tables(self::TABLES['pk_event']), 'the PK tables were not asked for');
        $this->assertFalse($this->moduleOn('EventWeeklyStar'));
        foreach (['events', 'charge_king'] as $slug) {
            $this->assertSame(count(self::PERMISSIONS[$slug]), $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS[$slug])->count(), "{$slug}: its permissions");
            foreach (self::LEAVES[$slug] as $leaf) {
                $this->assertSame(1, $c->table('admin_menu')->where('uri', $leaf)->count(), "{$slug}: menu leaf {$leaf}");
            }
        }
        // open them
        [$code, $out] = $this->runArtisan(['feature:open', 'events', 'charge_king']);
        $this->assertSame(0, $code, $out);
        $routes = $this->routes();
        $this->assertGreaterThan(0, $routes['events'], 'the reports screen is there');
        $this->assertGreaterThan(0, $routes['charge_king']);
        $this->assertSame(0, $routes['weekly_star'] + $routes['pk_event'], 'and nothing of the add-ons that are not installed');

        // ---- the second add-on (events is already there): adds only its own
        [$code, $out] = $this->runArtisan(['feature:install', 'weekly_star', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(0, $this->switchOf('weekly_star'), 'weekly_star: installed CLOSED');
        $this->runArtisan(['feature:open', 'weekly_star']);
        $this->assertSame(10, $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS['weekly_star'])->count());
        $this->assertSame(1, $c->table('admin_menu')->where('uri', 'weekly-events-new')->count());
        $routes = $this->routes();
        $this->assertGreaterThan(0, $routes['weekly_star']);
        $this->assertTrue($this->hasUri('weekly-star-view'), 'its public page');
        $this->assertTrue($this->hasUri('admin/weekly-events-new'), 'its admin screen');
        $this->assertFalse($this->hasUri('pk-event-view'), 'not the PK page');

        // ---- an install is EMPTY: the rules pages (with the address of their public page, which the banners read) are the only rows it plants;
        // no round, no prize, no gift link: those are the admin's
        foreach (['weekly_stars', 'weekly_star_gifts', 'rewards', 'winners', 'winner_rewards', 'charge_events', 'reward_charges'] as $table) {
            $this->assertSame(0, $c->table($table)->count(), "{$table}: an install plants no data");
        }
        $this->assertSame('/weekly-star-view', $c->table('general_roles')->where('type', 'weekly_star')->value('url'), 'the weekly star rules page points at its page');
        $this->assertSame('/charge-king-view', $c->table('general_roles')->where('type', 'charge_event')->value('url'), 'the charge king rules page points at its page');

        // ---- the rest: PK, only where the base can install it (a closed feature, or one the first-party catalogue does not name, is skipped)
        $slugs = ['events', 'weekly_star', 'charge_king'];
        [$planCode, $planOut] = $this->runArtisan(['feature:install', 'pk_event']);
        if ($planCode !== 0) {
            // the skip is not silent: PK is refused for the one reason it is expected to be (the first-party catalogue does not name it); any other reason fails here
            $this->assertStringContainsString(
                "'pk_event' is not a first-party catalogue name",
                $planOut,
                'pk_event is skipped only because it is not in the first-party catalogue; the install was refused for another reason: ' . $planOut
            );
        } else {
            [$code, $out] = $this->runArtisan(['feature:install', 'pk_event', '--apply', '--force']);
            $this->assertSame(0, $code, $out);
            $this->assertSame(array_fill_keys(self::TABLES['pk_event'], true), $this->tables(self::TABLES['pk_event']));
            $slugs[] = 'pk_event';
        }

        // ---- open every switch of what is installed, in one command
        [$code, $out] = $this->runArtisan(array_merge(['feature:open'], $slugs));
        $this->assertSame(0, $code, $out);
        foreach ($slugs as $slug) {
            $this->assertSame(1, $this->switchOf($slug), $slug);
        }
        $installed = $this->footprint();
        $this->assertSame(array_sum(array_map(fn ($slug) => count(self::PERMISSIONS[$slug]), $slugs)), $installed['permissions'], 'the whole panel, planted by the commands');
    }
}
