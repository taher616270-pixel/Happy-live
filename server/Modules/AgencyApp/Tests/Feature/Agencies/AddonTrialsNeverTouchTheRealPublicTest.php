<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Features\FeatureAssets;
use Modules\AgencyApp\Tests\Support\SandboxedArtisan;
use Tests\TestCase;

/**
 * An add-on trial publishes the add-on's files and removes them again (feature:install, feature:remove, then install again). It used
 * to do that to the checkout's own public/: a run cut at the time limit after 'remove' and before 'install again' (the machine was
 * loaded, +164 s of 180) left the checkout without public/css/pages/form-public.css, and git status showed it as deleted.
 *
 * The trial's child now has a public_path() of its own (SandboxedArtisan). Here a child does exactly what the two commands do to
 * public/ (FeatureAssets::publish, then ::unpublish, both on the default public_path()), is cut while it is still running, and every
 * file of the checkout's public/ is read back as it was. The launcher also refuses to delete anything but a trial's own temp folder.
 */
class AddonTrialsNeverTouchTheRealPublicTest extends TestCase
{
    private ?SandboxedArtisan $sandbox = null;

    /** a module this test published into the real public/ itself (a clean checkout holds no published module): taken away again at the end */
    private ?string $publishedFixture = null;

    protected function tearDown(): void
    {
        $this->sandbox?->clean();
        if ($this->publishedFixture !== null) {
            FeatureAssets::unpublish($this->publishedFixture);
        }
        parent::tearDown();
    }

    private function trialFolder(): string
    {
        $dir = sys_get_temp_dir() . '/' . SandboxedArtisan::PREFIX . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);

        return $dir;
    }

    public function test_a_run_cut_in_the_middle_leaves_every_real_file_as_it_was(): void
    {
        // a module whose published files the checkout's public/ holds, every one byte for byte: the kind feature:remove deletes
        $module = null;
        foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            $files = FeatureAssets::files($dir);
            $same = array_filter($files, fn (string $source, string $relative): bool => is_file(base_path('public/' . $relative))
                && hash_file('sha256', base_path('public/' . $relative)) === hash_file('sha256', $source), ARRAY_FILTER_USE_BOTH);
            if ($files !== [] && count($same) === count($files)) {
                $module = $dir;
                break;
            }
        }
        if ($module === null) {
            // a clean checkout (the CI's) has no module published: publish one whose files are not in public/ at all, so taking them away
            // at the end touches nothing that was there before
            foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) ?: [] as $dir) {
                $files = FeatureAssets::files($dir);
                if ($files !== [] && array_filter(array_keys($files), fn (string $relative): bool => file_exists(base_path('public/' . $relative))) === []) {
                    $this->publishedFixture = $dir;
                    FeatureAssets::publish($dir);
                    $module = $dir;
                    break;
                }
            }
        }
        $this->assertNotNull($module, 'the fixture: a module whose packaged files are all in the real public/ unchanged');
        $files = FeatureAssets::files($module);

        $before = SandboxedArtisan::fingerprintOfRealPublic($module);
        $this->assertNotContains(null, $before['assets'], 'every file of the module is in the real public/ (the unit it would take away)');

        $this->sandbox = new SandboxedArtisan($this->trialFolder());
        $body = '$module = ' . var_export($module, true) . ";\n"
            . 'fwrite(STDOUT, "PUBLIC=" . public_path() . "\n");' . "\n"
            . 'fwrite(STDOUT, "PUBLISHED=" . \App\Features\FeatureAssets::publish($module) . "\n");' . "\n"
            . 'fwrite(STDOUT, "UNPUBLISHED=" . \App\Features\FeatureAssets::unpublish($module) . "\n");' . "\n"
            . 'sleep(120);'; // the run is not over: it would go on to install again
        $child = $this->sandbox->script('cut-in-the-middle.php', $body, ['APP_ENV' => 'testing']);
        $child->start();
        $deadline = microtime(true) + 150;
        while ($child->isRunning() && ! str_contains($child->getOutput(), 'UNPUBLISHED=') && microtime(true) < $deadline) {
            usleep(200000);
        }
        $out = $child->getOutput();
        $this->assertStringContainsString('UNPUBLISHED=', $out, "the child reached the removal:\n" . $child->getErrorOutput());
        $this->assertTrue($child->isRunning(), 'and is still running: the run is cut here, after the removal and before the install again');
        $child->stop(0);
        $this->assertFalse($child->isRunning());

        // the child's public_path() is the trial's own folder, never the checkout's
        $this->assertSame(1, preg_match('/^PUBLIC=(.+)$/m', $out, $m));
        $this->assertSame($this->sandbox->publicPath(), rtrim(str_replace('\\', '/', trim($m[1])), '/'));
        $this->assertNotSame(str_replace('\\', '/', base_path('public')), rtrim(str_replace('\\', '/', trim($m[1])), '/'));
        // and the removal really ran there: it published the module's files, took them away again, and left the folder empty
        $this->assertSame(1, preg_match('/^PUBLISHED=(\d+)$/m', $out, $published));
        $this->assertSame(1, preg_match('/^UNPUBLISHED=(\d+)$/m', $out, $removed));
        $this->assertSame(count($files), (int) $published[1]);
        $this->assertSame(count($files), (int) $removed[1]);
        $this->assertSame([], $this->filesUnder($this->sandbox->publicPath()));

        // every real file is where it was, byte for byte
        $after = SandboxedArtisan::fingerprintOfRealPublic($module);
        $this->assertSame($before['assets'], $after['assets'], 'the module\'s files in the real public/');
        $this->assertSame([], array_values(array_diff($before['files'], $after['files'])), 'no file of the real public/ is gone');
    }

    public function test_the_launcher_refuses_a_folder_that_is_not_a_trials_own_and_deletes_nothing_outside_it(): void
    {
        foreach (['', '/', base_path(), base_path('public'), sys_get_temp_dir(), sys_get_temp_dir() . '/addon-trial-', sys_get_temp_dir() . '/no-such-folder'] as $notATrial) {
            $this->assertFalse(SandboxedArtisan::isTrialFolder($notATrial), "'{$notATrial}'");
            try {
                new SandboxedArtisan($notATrial);
                $this->fail("a launcher was made for '{$notATrial}'");
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $other = sys_get_temp_dir() . '/not-a-trial-' . bin2hex(random_bytes(4));
        mkdir($other);
        $this->assertFalse(SandboxedArtisan::isTrialFolder($other), 'a temp folder with another name');
        rmdir($other);

        // a link inside the trial folder to a folder outside it: clean() takes the link, never what it points to
        $outside = sys_get_temp_dir() . '/outside-' . bin2hex(random_bytes(4));
        mkdir($outside);
        file_put_contents($outside . '/keep.txt', 'real');
        $this->sandbox = new SandboxedArtisan($this->trialFolder());
        $inside = $this->sandbox->publicPath();
        mkdir($inside, 0777, true);
        file_put_contents($inside . '/own.txt', 'own');
        $linked = @symlink($outside, $inside . '/link');
        $this->sandbox->clean();
        $this->assertDirectoryDoesNotExist($inside, 'the trial\'s own folder is gone');
        $this->assertFileExists($outside . '/keep.txt', $linked ? 'what the link pointed to is untouched' : 'outside folder (no link could be made on this machine)');
        @unlink($outside . '/keep.txt');
        @rmdir($outside);
    }

    /** @return list<string> */
    private function filesUnder(string $dir): array
    {
        $out = [];
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $out[] = $f->getPathname();
            }
        }

        return $out;
    }
}
