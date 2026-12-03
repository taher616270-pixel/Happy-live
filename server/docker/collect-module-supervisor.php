<?php

// Gathers the supervisor programs of the ENABLED modules (modules_statuses.json) into one folder the base supervisor file includes:
//   php docker/collect-module-supervisor.php jobs <out dir> [<app root>]
// A module keeps its programs in Modules/<Module>/deploy/supervisor/jobs/*.conf. A module that is absent or switched off
// contributes nothing, so a base alone has an empty folder (and no program for a command it does not have).
$variant = $argv[1] ?? '';
$out = rtrim($argv[2] ?? '', '/');
$root = rtrim($argv[3] ?? dirname(__DIR__), '/');
if (! in_array($variant, ['jobs'], true) || $out === '') {
    fwrite(STDERR, "usage: collect-module-supervisor.php jobs <out dir> [<app root>]\n");
    exit(2);
}
if (! is_dir($out) && ! mkdir($out, 0755, true)) {
    fwrite(STDERR, "cannot create $out\n");
    exit(1);
}
foreach (glob($out . '/*.conf') ?: [] as $old) {
    unlink($old);
}
$statusesFile = getenv('MODULES_STATUSES_FILE') ?: $root . '/modules_statuses.json';
$status = is_file($statusesFile) ? json_decode((string) file_get_contents($statusesFile), true) : [];
$n = 0;
foreach ((array) $status as $module => $enabled) {
    if ($enabled !== true || ! preg_match('/^[A-Za-z0-9]+$/', (string) $module)) {
        continue;
    }
    foreach (glob("$root/Modules/$module/deploy/supervisor/$variant/*.conf") ?: [] as $conf) {
        copy($conf, $out . '/' . $module . '--' . basename($conf));
        $n++;
    }
}
echo "$n module supervisor file(s) -> $out\n";
