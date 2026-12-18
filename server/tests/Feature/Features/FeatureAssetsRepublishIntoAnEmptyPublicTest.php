<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureAssets;
use Illuminate\Support\Facades\File;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\TestCase;

/**
 * A recreated app container starts with an empty public/ for the features (it is neither the image nor a volume), and its start runs
 * feature:assets against the switch file. That run must bring back every file of the features that are on, none of a feature that is off, write
 * nothing on the next start, and when one feature cannot publish, say which one and still publish the others.
 *
 * Two fixture features of the test's own (a CSS look and an image each), so the test runs the same on the base alone, with no Modules/ at all.
 */
final class FeatureAssetsRepublishIntoAnEmptyPublicTest extends TestCase
{
    use UsesAFixtureFeature;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['EventWeeklyStar' => 'events/weekly_star', 'Badge' => 'badges'] as $dir => $under) {
            $module = $this->fixtureFeature($dir, strtolower($dir));
            File::ensureDirectoryExists($module . '/' . FeatureAssets::SOURCE . '/' . $under . '/img');
            file_put_contents($module . '/' . FeatureAssets::SOURCE . '/' . $under . '/look.css', '.look{color:inherit}/*' . $dir . '*/');
            file_put_contents($module . '/' . FeatureAssets::SOURCE . '/' . $under . '/img/card.png', "\x89PNG\r\n\x1a\n" . $dir);
        }
        $this->public = $this->fixtureRoot . '/public';
        File::ensureDirectoryExists($this->public);
        $this->app->usePublicPath($this->public);
    }

    /** @return array<string,string> */
    private function filesOf(string $module): array
    {
        $files = FeatureAssets::files($this->fixtureRoot . '/Modules/' . $module);
        $this->assertNotEmpty($files, "{$module} ships public files");

        return $files;
    }

    public function test_an_empty_public_gets_every_file_of_the_enabled_features_and_none_of_a_disabled_one(): void
    {
        file_put_contents($this->fixtureStatuses, json_encode(['Badge' => false, 'EventWeeklyStar' => true]));
        $on = $this->filesOf('EventWeeklyStar');

        $this->artisan('feature:assets')
            ->expectsOutput('Feature assets published: ' . count($on) . ' file(s) written.')
            ->assertExitCode(0);

        foreach ($on as $relative => $source) {
            $this->assertFileExists($this->public . '/' . $relative);
            $this->assertSame(hash_file('sha256', $source), hash_file('sha256', $this->public . '/' . $relative), $relative);
        }
        $this->assertFileExists($this->public . '/events/weekly_star/look.css', 'the file the deploy checks after a recreate');
        foreach (array_keys($this->filesOf('Badge')) as $relative) {
            $this->assertFileDoesNotExist($this->public . '/' . $relative, 'a feature that is off stays off');
        }

        $this->artisan('feature:assets')
            ->expectsOutput('Feature assets published: 0 file(s) written.')
            ->assertExitCode(0);
    }

    public function test_with_no_variable_the_switch_file_is_the_one_at_the_root_of_the_app(): void
    {
        // the app container's start sets no MODULES_STATUSES_FILE (docker/app-entrypoint.sh): feature:assets then reads what the whole app reads
        $saved = [getenv('MODULES_STATUSES_FILE'), $_ENV['MODULES_STATUSES_FILE'] ?? null, $_SERVER['MODULES_STATUSES_FILE'] ?? null];
        putenv('MODULES_STATUSES_FILE');
        unset($_ENV['MODULES_STATUSES_FILE'], $_SERVER['MODULES_STATUSES_FILE']);
        try {
            $config = require config_path('modules.php');
        } finally {
            if ($saved[0] !== false) {
                putenv('MODULES_STATUSES_FILE=' . $saved[0]);
            }
            if ($saved[1] !== null) {
                $_ENV['MODULES_STATUSES_FILE'] = $saved[1];
            }
            if ($saved[2] !== null) {
                $_SERVER['MODULES_STATUSES_FILE'] = $saved[2];
            }
        }

        $this->assertSame(base_path('modules_statuses.json'), $config['activators']['file']['statuses-file']);
    }

    public function test_a_feature_that_cannot_publish_is_named_and_the_others_still_publish(): void
    {
        file_put_contents($this->fixtureStatuses, json_encode(['Badge' => true, 'EventWeeklyStar' => true]));
        $blocked = array_key_first($this->filesOf('Badge'));
        File::ensureDirectoryExists($this->public . '/' . $blocked);

        $this->artisan('feature:assets')
            ->expectsOutputToContain('Feature assets of Badge NOT published:')
            ->expectsOutput('Feature assets published: ' . count($this->filesOf('EventWeeklyStar')) . ' file(s) written.')
            ->assertExitCode(1);

        $this->assertFileExists($this->public . '/events/weekly_star/look.css', 'the feature after the failing one is published all the same');
    }
}
