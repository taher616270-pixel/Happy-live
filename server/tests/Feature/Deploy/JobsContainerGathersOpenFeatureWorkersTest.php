<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * The supervisor programs of the open features are gathered when the jobs container STARTS, from the switch file on the storage volume.
 * At build time that file does not exist, so a build-time gather left the folder empty and no feature worker ever ran.
 */
final class JobsContainerGathersOpenFeatureWorkersTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'collect-' . bin2hex(random_bytes(4));
        foreach (['Open' => 2, 'Shut' => 3] as $module => $files) {
            mkdir($this->dir . "/root/Modules/$module/deploy/supervisor/jobs", 0777, true);
            for ($i = 1; $i <= $files; $i++) {
                file_put_contents($this->dir . "/root/Modules/$module/deploy/supervisor/jobs/w$i.conf", "[program:{$module}$i]\n");
            }
        }
    }

    protected function tearDown(): void
    {
        $this->rm($this->dir);
    }

    private function rm(string $p): void
    {
        if (! str_starts_with($p, sys_get_temp_dir()) || ! str_contains($p, 'collect-')) {
            return;
        }
        foreach (is_dir($p) ? (scandir($p) ?: []) : [] as $f) {
            if ($f !== '.' && $f !== '..') {
                is_dir("$p/$f") ? $this->rm("$p/$f") : unlink("$p/$f");
            }
        }
        is_dir($p) ? rmdir($p) : null;
    }

    private function collect(?string $statuses): array
    {
        $file = $this->dir . '/storage-app/modules_statuses.json';
        @mkdir(dirname($file), 0777, true);
        if ($statuses !== null) {
            file_put_contents($file, $statuses);
        }
        $out = $this->dir . '/out';
        $script = dirname(__DIR__, 3) . '/docker/collect-module-supervisor.php';
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' jobs ' . escapeshellarg($out) . ' ' . escapeshellarg($this->dir . '/root');
        $env = ['MODULES_STATUSES_FILE' => $file, 'PATH' => (string) getenv('PATH'), 'SystemRoot' => (string) getenv('SystemRoot')];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        $this->assertSame(0, proc_close($p));

        $names = array_map('basename', glob($out . '/*.conf') ?: []);
        sort($names);

        return $names;
    }

    public function test_only_the_open_features_workers_are_gathered(): void
    {
        $this->assertSame(['Open--w1.conf', 'Open--w2.conf'], $this->collect('{"Open":true,"Shut":false}'));
    }

    public function test_opening_the_other_feature_adds_its_workers_and_closing_all_leaves_none(): void
    {
        $this->assertCount(5, $this->collect('{"Open":true,"Shut":true}'));
        $this->assertSame([], $this->collect('{"Open":false,"Shut":false}'));
    }

    public function test_a_base_alone_with_no_switch_file_gathers_nothing(): void
    {
        $this->assertSame([], $this->collect(null));
    }

    public function test_the_container_gathers_at_start_from_the_volume_and_the_build_does_not(): void
    {
        $root = dirname(__DIR__, 3);
        $entry = (string) file_get_contents($root . '/docker/jobs-entrypoint.sh');
        $docker = (string) file_get_contents($root . '/Dockerfile-jobs');

        $this->assertStringContainsString('/app/storage/app/modules_statuses.json', $entry);
        $this->assertLessThan(strpos($entry, 'exec /usr/bin/supervisord'), strpos($entry, 'collect-module-supervisor.php jobs'), 'gather first, then supervisord');
        $this->assertStringNotContainsString('RUN php /app/docker/collect-module-supervisor.php', $docker);
        $this->assertStringContainsString('CMD ["/app/docker/jobs-entrypoint.sh"]', $docker);
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_base_files_do_not_name_a_feature(): void
    {
        $root = dirname(__DIR__, 3);
        $names = array_map('basename', glob($root . '/Modules/*', GLOB_ONLYDIR) ?: []);
        $this->assertNotEmpty($names);
        foreach (['docker/jobs-entrypoint.sh', 'docker/collect-module-supervisor.php', 'docker/jobs-supervisor.conf', 'Dockerfile-jobs'] as $file) {
            $text = (string) file_get_contents($root . '/' . $file);
            foreach ($names as $name) {
                $this->assertDoesNotMatchRegularExpression('/\b' . preg_quote($name, '/') . '\b/', $text, "$file names the feature $name");
            }
        }
    }
}
