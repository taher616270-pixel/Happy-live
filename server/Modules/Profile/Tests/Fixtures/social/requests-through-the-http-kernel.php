<?php

/**
 * Boots the application in THIS process (the caller sets DB_DATABASE and MODULES_STATUSES_FILE, so which modules are on is the
 * caller's), mints a service token for the user it is given, then sends the requests it is given through the HTTP kernel with the token it got.
 * Prints one JSON line: [{"status":200,"body":"..."}, ...] in the order of the requests.
 *
 *   php requests-through-the-http-kernel.php <user-id> <device-token> <METHOD> <path> [<json-body>] [<METHOD> <path> [<json-body>]] ...
 *
 * A request's body is optional: an argument that starts with "{" after a path is its JSON body.
 */

use Illuminate\Http\Request;

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

[, $userId, $device] = $argv;
$rest = array_slice($argv, 3);

$send = function (string $method, string $path, array $body, ?string $token) use ($kernel, $device): array {
    $server = ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_DEVICE_TOKEN' => $device];
    if ($token !== null) {
        $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    }
    $response = $kernel->handle(Request::create($path, $method, $body, [], [], $server));

    return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent()];
};

$kernel->handle(Request::create("/up", "GET"));
// the base alone has no sign-in method: a service token for the user (it skips the latest-device check)
$token = \App\Models\User::query()->findOrFail((int) $userId)->createToken('profile-test', \App\Support\DeviceSessionTokens::SERVICE_ABILITIES)->plainTextToken;
$out = [];

while ($rest !== []) {
    $method = strtoupper((string) array_shift($rest));
    $path = (string) array_shift($rest);
    $body = [];
    if ($rest !== [] && str_starts_with((string) $rest[0], '{')) {
        $body = json_decode((string) array_shift($rest), true) ?: [];
    }
    $out[] = $send($method, $path, $body, $token);
}

echo json_encode($out), "\n";
