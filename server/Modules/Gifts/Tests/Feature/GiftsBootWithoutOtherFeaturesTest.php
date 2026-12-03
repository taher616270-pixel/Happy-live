<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The gifts and the lucky gifts are on, and so is what they require (wallet, animated media); no other feature is on the server.
 * The app must boot. A table missing is not enough to prove that: the CLASSES of the other features (administrative positions,
 * ranking, rewards, levels...) must not be loadable at all, as on a server that never had them.
 *
 * A child `php artisan list` runs with an autoload prepend that wraps composer's loader and refuses every class of a feature that is
 * not allowed; the wrapper writes down which classes were asked for and refused. The structural test below pins the rule that keeps
 * it true: outside a callAfterResolving (or behind a class_exists) the gifts name no class of another feature.
 */
final class GiftsBootWithoutOtherFeaturesTest extends TestCase
{
    /** the features the gifts and the lucky gifts require, by module folder */
    private const ALLOWED = ['Gifts', 'LuckyGifts', 'Wallet', 'AnimatedMedia'];

    /** the wallet's own provider names PaymentGateways\Entities\ShippingAgency while it boots (WalletServiceProvider::boot): not the gifts' to fix, kept loadable here */
    private const LEAKED_BY_A_REQUIRED_FEATURE = ['PaymentGateways'];

    /** @return list<string> the namespaces of the modules that are not allowed */
    private function hiddenNamespaces(): array
    {
        $hidden = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $folder = basename(dirname($file));
            if (in_array($folder, [...self::ALLOWED, ...self::LEAKED_BY_A_REQUIRED_FEATURE], true)) {
                continue;
            }
            $hidden[] = 'Modules\\' . $folder . '\\';
        }

        return $hidden;
    }

    public function test_the_app_boots_with_only_the_gifts_and_what_they_require(): void
    {
        $dir = sys_get_temp_dir() . '/gifts-boot-' . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $statuses = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        foreach (array_keys($statuses) as $module) {
            $statuses[$module] = in_array($module, self::ALLOWED, true);
        }
        file_put_contents($dir . '/modules_statuses.json', json_encode($statuses));
        file_put_contents($dir . '/refused.txt', '');
        file_put_contents($dir . '/prepend.php', '<?php
$hidden = ' . var_export($this->hiddenNamespaces(), true) . ';
$log = ' . var_export($dir . '/refused.txt', true) . ';
$composer = require ' . var_export(base_path('vendor/autoload.php'), true) . ';
$composer->unregister();
spl_autoload_register(static function (string $class) use ($composer, $hidden, $log): void {
    foreach ($hidden as $ns) {
        if (str_starts_with($class, $ns)) {
            file_put_contents($log, $class . "\n", FILE_APPEND);
            return;
        }
    }
    $composer->loadClass($class);
}, true, true);
');

        $p = new Process([PHP_BINARY, '-d', 'auto_prepend_file=' . $dir . '/prepend.php', base_path('artisan'), 'list'], base_path(), [
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $dir . '/modules_statuses.json',
        ], null, 600);
        $p->setInput('');
        $p->run();
        $out = $p->getOutput() . $p->getErrorOutput();
        $refused = array_values(array_unique(array_filter(explode("\n", (string) file_get_contents($dir . '/refused.txt')))));
        @unlink($dir . '/prepend.php');
        @unlink($dir . '/refused.txt');
        @unlink($dir . '/modules_statuses.json');
        @rmdir($dir);

        $this->assertSame(0, $p->getExitCode(), "the app must boot with only the gifts' requirements; classes of other features it asked for: " . implode(', ', $refused) . "\n" . substr($out, 0, 1500));
        $this->assertStringContainsString('feature:install', $out);
    }

    public function test_outside_a_deferred_hook_the_gifts_name_no_class_of_a_feature_they_do_not_require(): void
    {
        $allowed = implode('|', self::ALLOWED);
        // classes that are only ever loaded from inside a callAfterResolving of the other feature's own registry
        $deferred = [
            'Modules/Gifts/Services/GiftsScoreHistory.php', 'Modules/LuckyGifts/Services/LuckyScoreHistory.php',
            'Modules/Gifts/Support/GiftRewardKind.php', 'Modules/Gifts/Services/LevelImageByAmount.php',
            'Modules/Gifts/Services/GiftsAreaSources.php',
        ];
        $offences = [];
        foreach (['Gifts', 'LuckyGifts'] as $module) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path("Modules/{$module}"), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/') || str_contains($path, '/Database/')) {
                    continue;
                }
                $relative = substr($path, strlen(str_replace('\\', '/', base_path())) + 1);
                if (in_array($relative, $deferred, true)) {
                    continue;
                }
                foreach (file($path) as $n => $line) {
                    if (preg_match('/^\s*(\*|\/\/)/', $line) || ! preg_match('/Modules\\\\+(?!(?:' . $allowed . ')\\\\)[A-Za-z]+\\\\/', $line)) {
                        continue;
                    }
                    if (str_contains($line, 'callAfterResolving') || str_contains($line, 'class_exists')) {
                        continue;
                    }
                    $offences[] = $relative . ':' . ($n + 1) . '  ' . trim($line);
                }
            }
        }
        $provider = (string) file_get_contents(base_path('Modules/Gifts/Providers/GiftsServiceProvider.php'));
        $this->assertMatchesRegularExpression('/' . preg_quote('class_exists(\Modules\AdminPositions\Support\Area\AreaBoards::class)', '/') . '\)\s*\{\s*' . preg_quote('\Modules\Gifts\Services\GiftsAreaSources::register();', '/') . '/', $provider, 'the area boards are registered only where the positions are');
        $this->assertSame([], $offences, "a class of a feature that is not required, named outside callAfterResolving / class_exists:\n" . implode("\n", $offences));
    }
}
