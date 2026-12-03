<?php

/**
 * Boots the application in THIS process (the caller sets DB_DATABASE and MODULES_STATUSES_FILE, so which modules are on is the
 * caller's) and sends one phone + password sign-in through the HTTP kernel. Prints "<status>\n<body>".
 *
 *   php login-through-the-http-kernel.php <phone> <password> <device-token> [<path>=/api/auth/login]
 */

use Illuminate\Http\Request;

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

[, $phone, $password, $device] = $argv;
$path = $argv[4] ?? '/api/auth/login';

$request = Request::create($path, 'POST', [
    'type' => 'phone_pass', 'phone' => $phone, 'password' => $password, 'device_token' => $device,
], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_DEVICE_TOKEN' => $device]);

$response = $kernel->handle($request);
echo $response->getStatusCode(), "\n", $response->getContent(), "\n";
