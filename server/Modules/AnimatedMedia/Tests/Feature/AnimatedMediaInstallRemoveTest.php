<?php

declare(strict_types=1);

namespace Modules\AnimatedMedia\Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * animated_media through the REAL commands (plans only: a plan writes nothing, so the shared test database and public/ are untouched):
 *  - feature:install answers a clean plan (the signature matches the module, no table, no migration);
 *  - feature:remove is refused while a feature that requires it is on, and is a clean plan once every one of them is off.
 */
final class AnimatedMediaInstallRemoveTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/animated-media-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** @return list<string> the module folders whose feature.json requires animated_media */
    private function dependents(): array
    {
        $names = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            foreach ($manifest['requires'] ?? [] as $entry) {
                if (str_starts_with((string) $entry, 'animated_media@')) {
                    $names[] = basename(dirname($file));
                }
            }
        }

        return $names;
    }

    /** @param array<string, bool> $overrides module => on @return array{0:int,1:string} */
    private function plan(array $args, array $overrides = []): array
    {
        $statuses = array_merge((array) json_decode((string) file_get_contents(base_path('modules_statuses.json')), true), $overrides);
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 300);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/\e\[[0-9;]*m|^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    public function test_the_features_that_use_it_say_so(): void
    {
        foreach (['Mall', 'Achievement', 'Badge', 'Emoji', 'RoomBoom', 'Gifts'] as $module) {
            $this->assertContains($module, $this->dependents(), "{$module} requires animated_media");
        }
    }

    public function test_install_plan_is_clean(): void
    {
        [$code, $out] = $this->plan(['feature:install', 'animated_media']);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('animated_media', $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        $this->assertStringNotContainsString('first_party_name', $out, 'the signature matches the module');
    }

    public function test_remove_is_refused_while_a_feature_that_uses_it_is_on_and_clean_once_they_are_off(): void
    {
        [$code, $out] = $this->plan(['feature:remove', 'animated_media']);
        $this->assertNotSame(0, $code, $out);
        $this->assertMatchesRegularExpression('/\b(mall|emoji|gifts|achievement|room_boom|badges)\b/i', $out, 'it names who needs it');

        [$code, $out] = $this->plan(['feature:remove', 'animated_media'], array_fill_keys($this->dependents(), false));
        $this->assertSame(0, $code, $out);
    }
}
