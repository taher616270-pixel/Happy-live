<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * A new server has docker and nothing else: no PHP. Up to 1.1.8 the first install of docs/INSTALL.md made APP_KEY with `php -r`, and a feature
 * put in Modules/ with the server (Wallet needs maatwebsite/excel) stopped the build with "is not in composer.lock", because the archive's lock
 * does not list the packages of a feature. Both were known stops that only the market guide got past.
 */
class FirstInstallNeedsNoPhpOnTheHostTest extends TestCase
{
    public function test_no_command_of_the_first_install_runs_php_on_the_host(): void
    {
        $first = self::firstInstall();
        preg_match('/^\| `APP_KEY` \|[^\n]*$/m', $first, $row);

        $this->assertNotEmpty($row, 'INSTALL.md has no APP_KEY row in step 2');
        $this->assertStringContainsString('openssl rand -base64 32', $row[0], 'APP_KEY is not made with openssl');
        $this->assertDoesNotMatchRegularExpression('/`php[ `]/', $row[0], 'the APP_KEY row asks for php on the host');
        preg_match_all('/```bash\n(.*?)```/s', $first, $blocks);
        foreach (preg_split('/\n/', implode("\n", $blocks[1])) as $line) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(sudo\s+)?php\s/', $line, 'a command of the first install runs php on the host');
        }
    }

    public function test_a_feature_put_in_with_the_server_gets_its_packages_before_the_build(): void
    {
        $first = self::firstInstall();
        $put = strpos($first, 'mv ../feature.unzip/server Modules/<Module>');
        $packages = strpos($first, 'appgo-composer php tools/feature-packages.php --update /app');
        $build = strpos($first, 'docker compose up -d --build');

        $this->assertNotFalse($put, 'step 4 no longer puts a feature in Modules/');
        $this->assertNotFalse($packages, 'the first install does not add the packages of the features to composer.lock');
        $this->assertNotFalse($build);
        $this->assertTrue($put < $packages && $packages < $build, 'the packages are not added between putting the feature in and the build');
        $this->assertStringContainsString('docker build --target base -t appgo-base -f Dockerfile-octana .', $first, 'the packages are not added on the PHP of the image');
    }

    /** docs/INSTALL.md from its start to step 5 */
    private static function firstInstall(): string
    {
        $text = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3).'/docs/INSTALL.md'));
        $end = strpos($text, "\n## 5. ");
        self::assertNotFalse($end, 'INSTALL.md has no step 5');

        return substr($text, 0, $end);
    }
}
