<?php

// One contender of BannerRequestRaceTest (own PHP process, own DB connection).
// usage: php request_race_worker.php <mode> <startAt> <json-args>
chdir(dirname(__DIR__, 6));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// the places a request can be approved for are the announced ones: this process announces the two of the test, whatever else booted announced
App\Support\StripPlaces::flush();
App\Support\StripPlaces::announce('qa_strip_a', 'qa', 'QA strip A', country: true);
App\Support\StripPlaces::announce('qa_strip_b', 'qa', 'QA strip B');

[, $mode, $start, $json] = $argv;
$a = json_decode($json, true);

$app['auth']->shouldUse('admin');
$app['auth']->guard('admin')->setUser(App\Models\Admin::findOrFail($a['adm']));

while (microtime(true) < (float) $start) {
    usleep(200);
}

try {
    switch ($mode) {
        case 'reject':
            echo app(Modules\Banners\Services\BannerRequestDecisions::class)->reject((int) $a['r'], (int) $a['adm'], 'W') ? 'REJECTED' : 'TURNED_AWAY';
            break;
        case 'approve':
            echo app(Modules\Banners\Services\BannerRequestDecisions::class)->approve((int) $a['r'], (int) $a['adm'], 'W') ? 'APPROVED' : 'TURNED_AWAY';
            break;
    }
} catch (Throwable $e) {
    echo 'EX ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 100) . ' @' . basename($e->getFile()) . ':' . $e->getLine();
}
