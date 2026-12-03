<?php

namespace Modules\Chat\Tests\LinkPreview;

use Modules\Chat\Support\LinkPreview\CurlTransport;
use Modules\Chat\Support\LinkPreview\Target;
use PHPUnit\Framework\TestCase;

/**
 * The real transport against a real local web (php -S on a free 127.0.0.1 port, started and stopped here): the pin of the connection to the checked address,
 * a redirect that is reported and not followed, a proxy in the environment that is never used, and the cap on the body. Nothing leaves the machine.
 */
final class CurlTransportTest extends TestCase
{
    private static $process;

    private static int $port;

    public static function setUpBeforeClass(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        self::$process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/../Support/curl_server_router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/chat-curl-test-out.txt', 'w'], 2 => ['file', sys_get_temp_dir() . '/chat-curl-test-err.txt', 'w']],
            $pipes,
        );
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', self::$port, $code, $message, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100_000);
        }
        self::fail('the local web did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }
    }

    private function target(string $host, string $path = '/page', string $ip = '127.0.0.1', ?string $urlHost = null): Target
    {
        return new Target('http://' . ($urlHost ?? $host) . ':' . self::$port . $path, 'http', $host, self::$port, $ip, false);
    }

    private function get(Target $target, array $types = ['text/html'], int $max = 4096): ?array
    {
        return (new CurlTransport())->get($target, 'text/html', $types, $max, 3.0);
    }

    public function test_the_connection_goes_to_the_pinned_address_for_a_name_nobody_can_resolve(): void
    {
        $answer = $this->get($this->target('pinned-name.invalid'));

        $this->assertNotNull($answer, 'the name only exists in the pin: the connection used it');
        $this->assertSame(200, $answer['status']);
        $this->assertStringContainsString('HIT pinned-name.invalid:' . self::$port, $answer['body']);
    }

    public function test_a_name_with_a_dot_at_its_end_does_not_get_around_the_pin(): void
    {
        // localhost answers 127.0.0.1, where the web listens; the pin says 127.0.0.2, where nothing listens: the address that answers must be the pinned one
        $this->assertNull($this->get($this->target('localhost', '/page', '127.0.0.2', 'localhost.')), 'the url with the dot reached the resolver, and the belt refused it');
        $this->assertNull($this->get($this->target('localhost', '/page', '127.0.0.2')), 'without the dot the pin holds');
    }

    public function test_a_redirect_is_reported_and_never_followed(): void
    {
        $answer = $this->get($this->target('pinned-name.invalid', '/redirect'));

        $this->assertSame(302, $answer['status']);
        $this->assertSame('/page', $answer['location']);
        $this->assertStringNotContainsString('HIT', $answer['body'], 'the page it points at was not fetched');
    }

    public function test_a_proxy_in_the_environment_is_never_used(): void
    {
        $names = ['http_proxy', 'HTTP_PROXY', 'all_proxy'];
        $saved = array_map(fn ($n) => getenv($n), $names);
        foreach ($names as $name) {
            putenv($name . '=http://127.0.0.1:1');
        }
        try {
            $answer = $this->get($this->target('pinned-name.invalid'));
        } finally {
            foreach ($names as $i => $name) {
                $saved[$i] === false ? putenv($name) : putenv($name . '=' . $saved[$i]);
            }
        }

        $this->assertNotNull($answer, 'the request went straight to the pinned address, not to the proxy that is down');
        $this->assertSame(200, $answer['status']);
    }

    public function test_the_body_is_cut_at_the_cap_and_said_to_be_cut(): void
    {
        $answer = $this->get($this->target('pinned-name.invalid', '/big'), ['text/html'], 1000);

        $this->assertTrue($answer['truncated']);
        $this->assertLessThanOrEqual(1000, strlen($answer['body']));
        $this->assertGreaterThan(0, strlen($answer['body']));
    }

    public function test_a_kind_of_answer_nobody_asked_for_is_dropped(): void
    {
        $this->assertNull($this->get($this->target('pinned-name.invalid', '/json')));
        $missing = $this->get($this->target('pinned-name.invalid', '/missing'));
        $this->assertSame(404, $missing['status'], 'a failure is reported as such, with no body');
        $this->assertSame('', $missing['body']);
    }

    public function test_only_http_and_https_are_spoken(): void
    {
        $this->assertNull((new CurlTransport())->get(new Target('gopher://127.0.0.1:' . self::$port . '/', 'gopher', '127.0.0.1', self::$port, '127.0.0.1', true), 'text/html', ['text/html'], 100, 2.0));
        $this->assertNull((new CurlTransport())->get(new Target('file:///etc/passwd', 'file', 'x', 80, '127.0.0.1', false), 'text/html', ['text/html'], 100, 2.0));
    }
}
