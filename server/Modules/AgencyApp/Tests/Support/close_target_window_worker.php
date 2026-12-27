<?php

/**
 * One side of "two schedulers close the same target window in the same moment" (see Modules\AgencyApp\Tests\Feature\Regression\TargetWindowClosedByTwoProcessesIsClosedOnceTest). A real process.
 *
 *   php close_target_window_worker.php "<the moment, UTC>"
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $moment] = $argv;
Carbon\Carbon::setTestNow(Carbon\Carbon::parse($moment, 'UTC'));
Tests\Support\TwoProcessRace::arrive();

try {
    $code = Illuminate\Support\Facades\Artisan::call('agencies:close-target-window', ['--wait' => 120]);
    echo 'ok ' . $code . "\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . substr($e->getMessage(), 0, 200) . "\n";
}
