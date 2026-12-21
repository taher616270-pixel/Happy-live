<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * The structure of the two images, checked without building them (the laptop has no docker; the build is checked by a person on appgo-test).
 * 17.7GB images came from: storage copied into the image and then copied again by chmod -R, two images with no layer in common, and build tools
 * (git, unzip, vim, composer, the -dev packages) shipped in the final image.
 */
final class DockerfilesShareTheirStagesTest extends TestCase
{
    private const SHARED = ['base', 'vendor', 'build', 'app'];

    /** @return array<string, list<string>> stage name => its instructions (continuations joined, comments and blanks dropped) */
    private function stages(string $file): array
    {
        $text = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $file);
        self::assertNotSame('', $text, $file);
        $stages = [];
        $current = null;
        $buffer = '';
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $trim = trim($line);
            if ($buffer === '' && ($trim === '' || $trim[0] === '#')) {
                continue;
            }
            $buffer .= ($buffer === '' ? '' : ' ') . rtrim($trim, '\\ ');
            if (str_ends_with($trim, '\\')) {
                continue;
            }
            if (preg_match('/^FROM\s+\S+\s+AS\s+(\S+)$/i', $buffer, $m)) {
                $current = $m[1];
            }
            self::assertNotNull($current, "$file: an instruction before the first FROM AS");
            $stages[$current][] = preg_replace('/\s+/', ' ', $buffer);
            $buffer = '';
        }

        return $stages;
    }

    /** @return array{0: array<string, list<string>>, 1: array<string, list<string>>} */
    private function both(): array
    {
        return [$this->stages('Dockerfile-octana'), $this->stages('Dockerfile-jobs')];
    }

    public function test_the_shared_stages_are_the_same_instructions_in_both_files_so_the_layers_are_stored_once(): void
    {
        [$octane, $jobs] = $this->both();
        foreach (self::SHARED as $stage) {
            self::assertArrayHasKey($stage, $octane, "octana has no stage $stage");
            self::assertArrayHasKey($stage, $jobs, "jobs has no stage $stage");
            self::assertSame($octane[$stage], $jobs[$stage], "stage $stage differs between Dockerfile-octana and Dockerfile-jobs: the layers are no longer shared");
        }
    }

    public function test_each_image_is_one_thin_stage_on_top_of_the_shared_app_stage(): void
    {
        [$octane, $jobs] = $this->both();
        self::assertSame(['base', 'vendor', 'build', 'app', 'octane-image'], array_keys($octane));
        self::assertSame(['base', 'vendor', 'build', 'app', 'jobs-image'], array_keys($jobs));
        self::assertSame('FROM app AS octane-image', $octane['octane-image'][0]);
        self::assertSame('FROM app AS jobs-image', $jobs['jobs-image'][0]);
        self::assertSame('FROM base AS vendor', $octane['vendor'][0]);
        self::assertSame('FROM vendor AS build', $octane['build'][0]);
        self::assertSame('FROM base AS app', $octane['app'][0]);
    }

    public function test_the_build_tools_never_reach_the_final_images(): void
    {
        foreach (['Dockerfile-octana', 'Dockerfile-jobs'] as $file) {
            $stages = $this->stages($file);
            foreach (['base', 'app', array_key_last($stages)] as $stage) {
                $text = implode("\n", $stages[$stage]);
                self::assertDoesNotMatchRegularExpression('/\b(git|unzip|vim)\b/', $text, "$file stage $stage installs a build tool");
                self::assertStringNotContainsString('composer:2', $text, "$file stage $stage carries composer");
            }
            self::assertStringContainsString('git unzip', implode("\n", $stages['vendor']), 'git and unzip are for the vendor stage only');
            self::assertStringContainsString('COPY --from=composer:2', implode("\n", $stages['vendor']));
            self::assertStringContainsString('COPY --from=build /app /app', implode("\n", $stages['app']), 'only /app leaves the build stage');
        }
    }

    public function test_swoole_has_its_own_retryable_layer_after_php_extensions(): void
    {
        foreach (['Dockerfile-octana', 'Dockerfile-jobs'] as $file) {
            $runs = array_values(array_filter($this->stages($file)['base'], fn (string $i): bool => str_starts_with($i, 'RUN ')));
            self::assertCount(2, $runs, "$file: PHP extensions and Swoole must be separate cached layers");
            self::assertStringContainsString('docker-php-ext-install', $runs[0]);
            self::assertStringContainsString('pecl install redis-6.3.0', $runs[0]);
            self::assertStringNotContainsString('pecl install swoole-6.2.1', $runs[0]);
            self::assertStringContainsString('apt-mark showmanual > /tmp/tgparty-apt-manual', $runs[0]);
            self::assertStringContainsString('pecl install swoole-6.2.1', $runs[1]);
            self::assertStringContainsString('docker-php-source delete', $runs[1]);
            self::assertStringContainsString('apt-get purge -y --auto-remove', $runs[1]);
            self::assertStringContainsString('rm -rf /var/lib/apt/lists/*', $runs[1]);
            self::assertStringContainsString('ldd', $runs[1]);
            self::assertStringContainsString('--mount=type=cache,target=/tmp/pear/cache', $runs[0]);
            self::assertStringContainsString('--mount=type=cache,target=/tmp/pear/cache', $runs[1]);
            self::assertMatchesRegularExpression('/dpkg-query --search \\| grep -v "\\^diversion by" \\| cut -d: -f1/', $runs[1]);
        }
    }

    public function test_ffmpeg_and_php_extensions_stay_in_the_image(): void
    {
        foreach (['Dockerfile-octana', 'Dockerfile-jobs'] as $file) {
            $run = implode("\n", $this->stages($file)['base']);
            foreach (['ffmpeg', 'libavcodec-extra', 'supervisor', 'procps', 'default-mysql-client', 'curl'] as $package) {
                self::assertStringContainsString($package, $run, "$file: $package");
            }
            foreach (['pdo_mysql', 'mbstring', 'exif', 'pcntl', 'bcmath', 'gd', 'zip', 'opcache', 'intl'] as $extension) {
                self::assertStringContainsString($extension, $run, "$file: $extension");
            }
            self::assertStringContainsString('pecl install redis-6.3.0', $run);
            self::assertStringContainsString('pecl install swoole-6.2.1', $run);
            self::assertStringContainsString('ffmpeg -version', $run);
            self::assertStringContainsString('extension_loaded($e)', $run);
        }
    }

    public function test_swoole_is_enabled_in_the_app_image_only(): void
    {
        [$octane, $jobs] = $this->both();
        self::assertStringContainsString('docker-php-ext-enable swoole', implode("\n", $octane['octane-image']));
        self::assertStringNotContainsString('docker-php-ext-enable swoole', implode("\n", $jobs['jobs-image']));
        self::assertStringNotContainsString('docker-php-ext-enable swoole', implode("\n", $jobs['base']));
        self::assertStringContainsString('cron', implode("\n", $jobs['jobs-image']));
        self::assertStringNotContainsString('cron', implode("\n", $octane['octane-image']));
    }

    public function test_storage_is_not_chmodded_as_a_whole_tree_and_the_symlink_and_dirs_are_baked(): void
    {
        foreach (['Dockerfile-octana', 'Dockerfile-jobs'] as $file) {
            $text = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $file);
            self::assertDoesNotMatchRegularExpression('#chmod -R 777 /app/storage /app/bootstrap(?!/cache)#', $text);
            $build = implode("\n", $this->stages($file)['build']);
            self::assertStringContainsString('chmod -R 777 /app/storage /app/bootstrap/cache', $build);
            self::assertStringContainsString('ln -sfn /app/storage/app/public /app/public/storage', $build);
            foreach (['/app/storage/logs', '/app/storage/jobs-logs', '/app/storage/app/public', '/app/storage/framework/views', '/app/bootstrap/cache'] as $dir) {
                self::assertStringContainsString($dir, $build, "$file: $dir is created in the image");
            }
            self::assertStringContainsString('php artisan view:cache', $build);
            self::assertStringContainsString('php tools/feature-packages.php /app', $build);
            self::assertStringContainsString('composer dump-autoload --optimize', $build);
        }
    }

    public function test_the_build_runs_with_the_file_cache_driver_and_no_redis(): void
    {
        foreach (['Dockerfile-octana', 'Dockerfile-jobs'] as $file) {
            $build = implode("\n", $this->stages($file)['build']);
            self::assertStringContainsString('CACHE_DRIVER=file', $build);
            self::assertStringNotContainsString('CACHE_DRIVER=array', $build);
            self::assertStringNotContainsString('optimize:clear', $build);
        }
    }

    public function test_composer_runs_only_in_stages_that_do_not_ship(): void
    {
        [$octane, $jobs] = $this->both();
        foreach ([[$octane, 'octane-image'], [$jobs, 'jobs-image']] as [$stages, $last]) {
            foreach (['base', 'app', $last] as $stage) {
                self::assertStringNotContainsString('composer install', implode("\n", $stages[$stage]));
                self::assertStringNotContainsString('composer dump-autoload', implode("\n", $stages[$stage]));
            }
        }
    }
}
