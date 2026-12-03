<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Events\Tests\Support\EventsEmptyServerTestCase;

/**
 * Half two of the install/remove trial (half one: EventsInstallRemoveTest; the shared scratch server: EventsEmptyServerTestCase).
 * Each half stays under the three-minute ceiling of one test file.
 *
 * The events, the king and weekly star are installed and opened with the real commands (their own assertions are half one's), then:
 *
 *   feature:remove events         refused while an add-on is on
 *   feature:remove <each>         the module off, its routes gone, the switch closed; every table, row and permission still there
 *   feature:install again         no migration, no new row anywhere, nothing dropped
 */
final class EventsRemoveAndReinstallTest extends EventsEmptyServerTestCase
{
    public function test_remove_each_and_install_again_on_a_server_that_had_them(): void
    {
        $this->buildTheEmptyServer();
        $c = \Illuminate\Support\Facades\DB::connection('ev');

        // ---- the setup: events + the king, then weekly star (each add-on brings what it sits on), then every switch opened
        foreach (['charge_king', 'weekly_star'] as $slug) {
            [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force']);
            $this->assertSame(0, $code, $out);
        }
        $slugs = ['events', 'weekly_star', 'charge_king'];
        [$code, $out] = $this->runArtisan(array_merge(['feature:open'], $slugs));
        $this->assertSame(0, $code, $out);
        foreach ($slugs as $slug) {
            $this->assertSame(1, $this->switchOf($slug), $slug);
        }
        $c->table('general_roles')->insert(['type' => 'zz_probe', 'desc_en' => 'a role the trial wrote', 'created_at' => now(), 'updated_at' => now()]);
        $c->table('charge_king_winners')->insert(['user_id' => 1, 'month' => '2026-09', 'rank' => 1, 'prize' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $rows = ['roles' => $c->table('general_roles')->count(), 'king' => $c->table('charge_king_winners')->count()];
        $installed = $this->footprint();
        $this->assertSame(array_sum(array_map(fn ($slug) => count(self::PERMISSIONS[$slug]), $slugs)), $installed['permissions'], 'the whole panel, planted by the commands');

        // ---- remove: refused while something on it is still on
        [$code, $out] = $this->runArtisan(['feature:remove', 'events', '--apply', '--force']);
        $this->assertNotSame(0, $code, 'the events cannot go while an add-on is on');
        $this->assertStringContainsString('cannot work without it', $out);
        $this->assertTrue($this->moduleOn('Events'));

        // ---- remove each add-on (the events last): detaches, deletes nothing
        foreach (array_values(array_intersect(['charge_king', 'pk_event', 'weekly_star', 'events'], $slugs)) as $slug) {
            [$code, $out] = $this->runArtisan(['feature:remove', $slug, '--apply', '--force']);
            $this->assertSame(0, $code, "{$slug}: {$out}");
            $this->assertFalse($this->moduleOn(self::SLUG_MODULE[$slug]), $slug);
            $this->assertSame(0, $this->switchOf($slug), "{$slug}: the switch is closed");
        }
        $kept = array_merge(...array_map(fn ($slug) => self::TABLES[$slug] ?? [], $slugs));
        $this->assertSame(array_fill_keys($kept, true), $this->tables($kept), 'every table survives');
        $this->assertSame($rows, ['roles' => $c->table('general_roles')->count(), 'king' => $c->table('charge_king_winners')->count()], 'and so does every row');
        $this->assertSame(
            ['permissions' => 0, 'menu' => 0, 'records' => 0, 'ran' => $installed['ran'], 'switch_rows' => $installed['switch_rows']],
            $this->footprint(),
            'the panel rows of the features (menu, permissions, their records) go with them; the migration rows and the switch rows stay'
        );
        $this->assertSame(array_fill_keys(array_keys(self::MARK), 0), $this->routes(), 'every route is gone on the next boot');

        // ---- install again: no migration, nothing new, nothing dropped
        [$code, $out] = $this->runArtisan(['feature:install', 'charge_king', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $again = $this->footprint();
        $this->assertSame(
            count(self::PERMISSIONS['events']) + count(self::PERMISSIONS['charge_king']),
            $again['permissions'],
            'a second install plants the panel of the events and the king again, and of no add-on that was not asked for'
        );
        $this->assertSame([$installed['ran'], $installed['switch_rows']], [$again['ran'], $again['switch_rows']], 'and adds no migration or switch row');
        $this->assertSame($rows, ['roles' => $c->table('general_roles')->count(), 'king' => $c->table('charge_king_winners')->count()], 'and drops nothing');
        $this->assertSame(0, $this->switchOf('charge_king'), 'still closed: opening is the owner\'s step');
        $routes = $this->routes();
        $this->assertGreaterThan(0, $routes['charge_king']);
        $this->assertSame(0, $routes['weekly_star'] + $routes['pk_event'], 'the add-ons that were not asked for stay off');
        [$code, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out, 'no migration is pending on the server that went through the whole trial');
    }
}
