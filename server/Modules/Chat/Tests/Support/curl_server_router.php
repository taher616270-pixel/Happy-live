<?php

// The router of the local web the CurlTransport tests talk to (php -S on 127.0.0.1). Never exposed: the tests start it on a free local port and stop it.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/page') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<title>HIT ' . ($_SERVER['HTTP_HOST'] ?? '') . '</title>';
} elseif ($path === '/redirect') {
    http_response_code(302);
    header('Location: /page');
    echo 'redirected';
} elseif ($path === '/big') {
    header('Content-Type: text/html');
    echo str_repeat('a', 2 * 1024 * 1024);
} elseif ($path === '/json') {
    header('Content-Type: application/json');
    echo '{}';
} else {
    http_response_code(404);
}
