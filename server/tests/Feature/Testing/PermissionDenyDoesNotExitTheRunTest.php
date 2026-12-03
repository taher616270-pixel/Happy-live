<?php

declare(strict_types=1);

namespace Tests\Feature\Testing;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * laravel-admin's Permission::error() hands its denial page to Pjax::respond(), which sends it and calls exit. This runs Pjax::respond() (the call that ends
 * the process; the denial page itself needs a signed-in admin to draw) in a child process, so the phpunit of this test is never the one that exits: in the
 * testing environment the page must come out as an HttpResponseException with status 403.
 */
final class PermissionDenyDoesNotExitTheRunTest extends TestCase
{
    private function child(string $env, bool $phpunitLoaded): string
    {
        $script = sys_get_temp_dir() . '/perm-deny-' . bin2hex(random_bytes(5)) . '.php';
        file_put_contents($script, <<<'PHP'
<?php
require $argv[1] . '/vendor/autoload.php';
if ($argv[2] === '1') {
    class_exists(PHPUnit\Framework\TestCase::class);
}
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app['request'] = Illuminate\Http\Request::create('/admin/x', 'GET');
echo "\nFILE " . (str_contains((new ReflectionClass(Encore\Admin\Middleware\Pjax::class))->getFileName(), 'Pjax-') ? 'PATCHED' : 'VENDOR');
try {
    Encore\Admin\Middleware\Pjax::respond(new Illuminate\Http\Response('denied page'));
    echo "\nRETURNED";
} catch (Illuminate\Http\Exceptions\HttpResponseException $e) {
    echo "\nTHROWN " . $e->getResponse()->getStatusCode() . ' ' . $e->getResponse()->getContent();
}
PHP);
        $child = new Process([PHP_BINARY, $script, base_path(), $phpunitLoaded ? '1' : '0'], base_path(), [...$this->childCacheEnv(), 'APP_ENV' => $env], null, 120);
        $child->run();
        @unlink($script);

        return $child->getOutput() . $child->getErrorOutput();
    }

    public function test_a_denied_page_is_thrown_as_a_403_response_exception_instead_of_exiting(): void
    {
        $out = $this->child('testing', true);

        $this->assertStringContainsString("\nTHROWN 403 denied page", $out, 'the child reached the catch: ' . substr($out, -300));
    }

    public function test_a_server_with_app_env_testing_but_no_phpunit_running_keeps_the_vendor_class(): void
    {
        $out = $this->child('testing', false);

        $this->assertStringContainsString("\nFILE VENDOR", $out, 'the seam stays out when phpunit is not the process: ' . substr($out, -300));
    }

    public function test_another_environment_keeps_the_vendor_class(): void
    {
        $out = $this->child('production', true);

        $this->assertStringContainsString("\nFILE VENDOR", $out, substr($out, -300));
    }
}
