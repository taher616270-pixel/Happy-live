<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Tests\Support\FeatureFixture;

/**
 * A feature of the test's own in a throw-away folder, for a test of the feature commands (install, upgrade, remove, verify, open): the commands
 * read their modules from config('features.modules_path') and their switches from modules.activators.file.statuses-file, and this points both at
 * the folder. No real feature (chat, bd...) is needed, so the test means the same on the base the buyer gets, with no Modules/ at all.
 */
trait UsesAFixtureFeature
{
    /** the throw-away folder that holds Modules/<dir>, modules_statuses.json and the lock file */
    protected string $fixtureRoot = '';

    protected string $fixtureStatuses = '';

    /**
     * @param array<string,mixed> $manifest keys that replace or add to the plain manifest (requires, slots...)
     */
    protected function fixtureFeature(string $dir, string $slug, bool $on = false, array $manifest = []): string
    {
        if ($this->fixtureRoot === '') {
            $this->fixtureRoot = sys_get_temp_dir() . '/fixture-feature-' . bin2hex(random_bytes(5));
            mkdir($this->fixtureRoot . '/Modules', 0777, true);
            $this->fixtureStatuses = $this->fixtureRoot . '/modules_statuses.json';
            file_put_contents($this->fixtureStatuses, '{}');
            config(['modules.activators.file.statuses-file' => $this->fixtureStatuses, 'features.modules_path' => $this->fixtureRoot . '/Modules']);
            $this->beforeApplicationDestroyed(function (): void {
                $this->removeTheFixtureRoot($this->fixtureRoot);
                $this->fixtureRoot = '';
            });
        }
        $path = $this->fixtureRoot . '/Modules/' . $dir;
        mkdir($path, 0777, true);
        file_put_contents($path . '/feature.json', json_encode(array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
        ], $manifest)));
        file_put_contents($path . '/module.json', json_encode(['name' => $dir, 'providers' => []]));
        FeatureFixture::complete($path);
        $statuses = json_decode((string) file_get_contents($this->fixtureStatuses), true) ?: [];
        $statuses[$dir] = $on;
        file_put_contents($this->fixtureStatuses, json_encode($statuses));
        DB::table('app_features')->where('slug', $slug)->delete();
        $this->beforeApplicationDestroyed(fn () => DB::table('app_features')->where('slug', $slug)->delete());

        return $path;
    }

    private function removeTheFixtureRoot(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) ?: [] as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->removeTheFixtureRoot($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }
}
