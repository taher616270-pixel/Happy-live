<?php

declare(strict_types=1);

namespace App\Support\Testing;

/**
 * Encore\Admin\Auth\Permission::error() hands the denial page to Encore\Admin\Middleware\Pjax::respond(), which sends it and calls exit: in a test that
 * ends the whole phpunit process in the middle of the run. In the testing environment the class is loaded from the vendor's own source with that one exit
 * turned into an HttpResponseException carrying the same page with status 403, which is what the real request cycle does with it. Nothing under vendor is
 * edited, and the class is only replaced when it has not been loaded yet (the vendor source must still have the exact statement, or this refuses to guess).
 *
 * Where the patched source lives: no eval. It is written once to storage/framework/testing/Pjax-<md5 of the patched source>.php (a different vendor version makes a
 * different file name, so a stale copy is never reused) and require_once-d from there; nothing deletes it by itself (storage/ is not in git): remove the folder
 * storage/framework/testing to clear it. When the vendor statement changed, a LogicException naming this class is thrown from the autoloader, which PHP prints as
 * the first line of the failure.
 */
final class PermissionDenyDoesNotExit
{
    private const CLASS_NAME = 'Encore\Admin\Middleware\Pjax';

    private const EXIT_STATEMENT = '/\(new static\(\)\)->handle\(Request::capture\(\), \$next\)->send\(\);\s*exit;/';

    public static function install(): void
    {
        if (class_exists(self::CLASS_NAME, false)) {
            return;
        }
        spl_autoload_register(static function (string $class): void {
            if ($class === self::CLASS_NAME) {
                self::load();
            }
        }, true, true);
    }

    private static function load(): void
    {
        $file = (string) (new \ReflectionClass(\Composer\Autoload\ClassLoader::class))->getFileName();
        $source = (string) file_get_contents(dirname($file, 2) . '/encore/laravel-admin/src/Middleware/Pjax.php');
        $patched = preg_replace(
            self::EXIT_STATEMENT,
            '$result = (new static())->handle(Request::capture(), $next); throw new \Illuminate\Http\Exceptions\HttpResponseException(response($result->getContent(), 403));',
            $source,
            -1,
            $count,
        );
        if ($count !== 1 || ! is_string($patched)) {
            throw new \LogicException('Encore Pjax::respond no longer has the statement this test seam replaces: update ' . self::class);
        }
        $dir = storage_path('framework/testing');
        is_dir($dir) || @mkdir($dir, 0777, true);
        $path = $dir . '/Pjax-' . md5($patched) . '.php';
        if (! is_file($path)) {
            // written aside and renamed: a second phpunit running at the same time never reads half of the file
            $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
            file_put_contents($tmp, $patched);
            if (! @rename($tmp, $path)) {
                @unlink($tmp);
            }
        }
        require_once $path;
    }
}
