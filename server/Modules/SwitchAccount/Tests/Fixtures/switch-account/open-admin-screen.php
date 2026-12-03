<?php

/**
 * Boots the application in THIS process, signs the given panel admin in and GETs one panel path through the HTTP kernel; prints
 * "<status>\n<body>". A denied panel page exits while it renders (Permission::check), so the caller runs this as a child process.
 *
 *   php open-admin-screen.php <admin_users.id> <path>
 */

use Illuminate\Http\Request;

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

[, $adminId, $path] = $argv;
$request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
$app->instance('request', $request);
$kernel->bootstrap();
$app['auth']->guard('admin')->loginUsingId((int) $adminId);

$response = $kernel->handle($request);
echo $response->getStatusCode(), "\n", $response->getContent(), "\n";
