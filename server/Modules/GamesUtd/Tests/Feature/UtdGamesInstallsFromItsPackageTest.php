<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Features\BaseCapabilities;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A server with a clean base, the features UTD Games requires and its package: the installer plans UTD Games from
 * that and asks for nothing else. The real modules are linked into a throw-away Modules/ folder, and the second test
 * leaves the wallet out.
 */
final class UtdGamesInstallsFromItsPackageTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/utd-games-package-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        if (! isset($this->root)) {
            parent::tearDown();

            return;
        }
        foreach (glob($this->root . '/Modules/*') ?: [] as $link) {
            is_link($link) ? unlink($link) : null;
        }
        @rmdir($this->root . '/Modules');
        @unlink($this->root . '/modules_statuses.json');
        @rmdir($this->root);
        parent::tearDown();
    }

    /** @return array<string,array{dir:string,manifest:array}> slug => the real module */
    private function real(): array
    {
        $out = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (is_array($m) && is_string($m['slug'] ?? null)) {
                $out[$m['slug']] = ['dir' => basename(dirname($file)), 'manifest' => $m];
            }
        }

        return $out;
    }

    /** The slugs UTD Games needs, found through `requires` (the base:* ones are the base). */
    private function needed(array $real, string $slug, array &$seen = []): array
    {
        if (isset($seen[$slug]) || ! isset($real[$slug])) {
            return array_keys($seen);
        }
        $seen[$slug] = true;
        foreach ((array) ($real[$slug]['manifest']['requires'] ?? []) as $r) {
            $dep = explode('@', (string) $r, 2)[0];
            if (! str_starts_with($dep, 'base:')) {
                $this->needed($real, $dep, $seen);
            }
        }

        return array_keys($seen);
    }

    private function link(array $real, string $slug): void
    {
        $this->assertTrue(symlink(base_path('Modules/' . $real[$slug]['dir']), $this->root . '/Modules/' . $real[$slug]['dir']));
    }

    private function installer(): FeatureInstaller
    {
        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, FirstPartyCatalogue::none(), null, new BaseCapabilities(['users' => 1, 'features' => 1, 'auth' => 1, 'notifier' => 2, 'settings' => 1]));
    }

    public function test_everything_it_requires_is_on_the_market_and_the_plan_asks_for_nothing_else(): void
    {
        $real = $this->real();
        $this->assertArrayNotHasKey('bundles', $real['games_utd']['manifest'], 'the games are inside UTD Games, not a unit beside it');
        $needed = array_diff($this->needed($real, 'games_utd'), ['games_utd']);
        $this->assertContains('wallet', $needed);
        $this->assertNotContains('games', $needed);

        foreach ($needed as $slug) {
            $listing = base_path('Modules/' . $real[$slug]['dir'] . '/market/listing.json');
            $this->assertFileExists($listing, "{$slug} is required by UTD Games but has no market page");
            $this->assertFalse((bool) (json_decode((string) file_get_contents($listing), true)['in_progress'] ?? true), "{$slug} is not published yet");
        }

        foreach (array_merge(['games_utd'], $needed) as $slug) {
            $this->link($real, $slug);
        }
        $plan = $this->installer()->plan('games_utd');

        $this->assertSame([], $plan['errors']);
        $this->assertSame('games_utd', end($plan['order']));
    }

    public function test_without_the_wallet_on_disk_the_plan_stops_naming_it(): void
    {
        $real = $this->real();
        foreach (array_diff($this->needed($real, 'games_utd'), ['wallet']) as $slug) {
            $this->link($real, $slug);
        }

        $errors = implode(' ', $this->installer()->plan('games_utd')['errors']);

        $this->assertStringContainsString("requires 'wallet' which is not on disk", $errors);
    }
}
