<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Support;

use Symfony\Component\Process\Process;

/**
 * artisan for a trial that installs and removes an add-on: the boot of /artisan with ONE difference, public_path() is a folder of
 * the trial's own.
 *
 * feature:install copies the add-on's files into public/ and feature:remove deletes them again (FeatureAssets, through
 * public_path()). A child given the real public/ and cut between the two (the run reaches the time limit, the machine is loaded)
 * leaves the checkout without those files, and the 'install again' step that puts them back is never reached. With this launcher the
 * child never has the real folder, so there is nothing to put back.
 *
 * The only thing deleted here is the trial's own temporary folder (clean()); a path that is not one is refused, never skipped
 * quietly and never emptied.
 */
final class SandboxedArtisan
{
    public const PREFIX = 'addon-trial-';

    /** the environment variable that hands runMany()'s child its commands (json) */
    private const COMMANDS = 'SANDBOXED_ARTISAN_COMMANDS';

    private readonly string $dir;

    /** @param string $dir the trial's temporary folder: sys_get_temp_dir()/addon-trial-<random>, already created */
    public function __construct(string $dir)
    {
        if (! self::isTrialFolder($dir)) {
            throw new \LogicException("not a trial's temporary folder: '{$dir}'");
        }
        $this->dir = self::normalize((string) realpath($dir));
    }

    /** a real folder, directly inside the system temp folder, named addon-trial-*: the only kind this class creates or deletes */
    public static function isTrialFolder(string $path): bool
    {
        if (trim($path) === '') {
            return false; // realpath('') is the current folder
        }
        $real = realpath($path);
        $temp = realpath(sys_get_temp_dir());
        if ($real === false || $temp === false || ! is_dir($real)) {
            return false;
        }
        $real = self::normalize($real);

        return dirname($real) === self::normalize($temp) && str_starts_with(basename($real), self::PREFIX) && strlen(basename($real)) > strlen(self::PREFIX);
    }

    public function publicPath(): string
    {
        return $this->dir . '/public';
    }

    /**
     * What the checkout's own public/ holds that a trial of this module could lose: the sha256 of each file the module publishes
     * (null when it is not there) and the path of every file in public/. Only read.
     *
     * @return array{assets: array<string, ?string>, files: list<string>}
     */
    public static function fingerprintOfRealPublic(string $moduleDir): array
    {
        $public = self::normalize(base_path('public'));
        $assets = [];
        foreach (array_keys(\App\Features\FeatureAssets::files($moduleDir)) as $relative) {
            $assets[$relative] = is_file($public . '/' . $relative) ? hash_file('sha256', $public . '/' . $relative) : null;
        }
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($public, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                $files[] = substr(self::normalize($file->getPathname()), strlen($public) + 1);
            }
        }
        sort($files);

        return ['assets' => $assets, 'files' => $files];
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     * @return array{0: int, 1: string} exit code and output
     */
    public function run(array $args, array $env): array
    {
        $p = new Process(array_merge([PHP_BINARY, $this->write('artisan.php', self::kernel())], $args), base_path(), $env, null, 600);
        $p->run();

        return [$p->getExitCode() ?? 1, $p->getOutput() . $p->getErrorOutput()];
    }

    /**
     * Several commands, one after the other, in ONE booted process: the boot and the hash of every module that each feature:install and
     * feature:remove starts with (8 to 25 s on a loaded machine) are paid once. For commands that are not meant to be a fresh process each:
     * the routes of a boot and a dry-run, the routes of a boot and the switch (what one command reads is never what the next one writes).
     * A command that changes what a boot loads (the module's switch in modules_statuses.json) is last, and what comes after it is a new process.
     *
     * @param  list<list<string>>  $commands  the argv tail of each, as run() takes it
     * @param  array<string, string>  $env
     * @return list<array{0: int, 1: string}> exit code and output of each command, in order
     */
    public function runMany(array $commands, array $env): array
    {
        $script = $this->write('artisan-many.php', self::manyKernel());
        $p = new Process([PHP_BINARY, $script], base_path(), array_merge($env, [self::COMMANDS => (string) json_encode($commands)]), null, 600);
        $p->run();

        // each command's output follows its marker line: @@trial-command <index> <exit code>@@
        $parts = preg_split('/^@@trial-command (\d+) (\d+)@@\r?\n/m', $p->getOutput(), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $found = [];
        for ($i = 1; $i + 2 < count($parts); $i += 3) {
            $found[(int) $parts[$i]] = [(int) $parts[$i + 1], $parts[$i + 2]];
        }
        $results = [];
        foreach (array_keys($commands) as $i) {
            // a process that stopped before a command (a fatal error of the boot) fails that command with everything it printed
            $results[] = $found[$i] ?? [1, 'the process stopped (exit ' . ($p->getExitCode() ?? '?') . ") before this command:\n" . $p->getOutput() . $p->getErrorOutput()];
        }
        $results[0][1] .= $p->getErrorOutput();

        return $results;
    }

    /**
     * A booted application with the trial's public path, running $body (php, no opening tag). Not started.
     *
     * @param  array<string, string>  $env
     */
    public function script(string $name, string $body, array $env): Process
    {
        return new Process([PHP_BINARY, $this->write($name, '$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();' . "\n" . $body)], base_path(), $env, null, 300);
    }

    /** the folder and all of it, after the checks of isTrialFolder() and for every entry that resolves inside it */
    public function clean(): void
    {
        self::remove($this->dir, $this->dir);
    }

    private function write(string $name, string $tail): string
    {
        $file = $this->dir . '/' . $name;
        $php = "<?php\n"
            . "// written by SandboxedArtisan: the boot of /artisan, with public_path() a folder of the trial's own\n"
            . "define('LARAVEL_START', microtime(true));\n"
            . 'require ' . var_export(base_path('vendor/autoload.php'), true) . ";\n"
            . '$app = require_once ' . var_export(base_path('bootstrap/app.php'), true) . ";\n"
            . '$app->usePublicPath(' . var_export($this->publicPath(), true) . ");\n"
            . $tail . "\n";
        file_put_contents($file, $php);

        return $file;
    }

    private static function kernel(): string
    {
        return '$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);' . "\n"
            . '$status = $kernel->handle($input = new Symfony\Component\Console\Input\ArgvInput, new Symfony\Component\Console\Output\ConsoleOutput);' . "\n"
            . '$kernel->terminate($input, $status);' . "\n"
            . 'exit($status);';
    }

    /** the commands of runMany(), each with its output in front of a marker line; the exit code of the process is 0, the codes are the markers' */
    private static function manyKernel(): string
    {
        return '$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);' . "\n"
            . '$status = 0;' . "\n"
            . '$input = null;' . "\n"
            . 'foreach (json_decode((string) getenv(' . var_export(self::COMMANDS, true) . '), true) as $i => $argv) {' . "\n"
            . '    $buffer = new Symfony\Component\Console\Output\BufferedOutput();' . "\n"
            . '    $status = $kernel->handle($input = new Symfony\Component\Console\Input\ArgvInput(array_merge([\'artisan\'], $argv)), $buffer);' . "\n"
            . '    echo "\n@@trial-command {$i} {$status}@@\n", $buffer->fetch(), "\n";' . "\n"
            . '}' . "\n"
            . '$kernel->terminate($input, $status);' . "\n"
            . 'exit(0);';
    }

    private static function normalize(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }

    private static function remove(string $path, string $root): void
    {
        if (is_link($path)) {
            // the link goes, what it points to is never followed
            @unlink($path) || @rmdir($path);

            return;
        }
        $real = realpath($path);
        // a link that leaves the folder, or anything that is not inside it, is not ours to touch
        if ($real === false || ! str_starts_with(self::normalize($real) . '/', $root . '/')) {
            return;
        }
        if (is_dir($real)) {
            foreach (scandir($real) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    self::remove($real . '/' . $entry, $root);
                }
            }
            @rmdir($real);
        } elseif (is_file($real)) {
            @unlink($real);
        }
    }
}
