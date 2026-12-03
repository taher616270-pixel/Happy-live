<?php

namespace Modules\Chat\Tests\LinkPreview;

use Modules\Chat\Support\LinkPreview\SafeFetcher;
use Modules\Chat\Tests\Support\FakeWeb;
use PHPUnit\Framework\TestCase;

/** The fetch checks the address again at every redirect, follows only so many, and takes only a 2xx of the kind asked for. */
final class SafeFetcherTest extends TestCase
{
    private FakeWeb $web;

    protected function setUp(): void
    {
        parent::setUp();
        $this->web = new FakeWeb();
        \Modules\Chat\Support\LinkPreview\HostGuard::resolveUsing(fn (string $host) => $this->web->dns[$host] ?? ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        FakeWeb::uninstall();
        parent::tearDown();
    }

    private function get(string $url): ?array
    {
        return (new SafeFetcher($this->web))->get($url, 'text/html', ['text/html'], 1000);
    }

    public function test_a_page_is_returned_with_its_final_address(): void
    {
        $this->web->page('https://a.example.com/', '<html>ok</html>');

        $answer = $this->get('https://a.example.com/');

        $this->assertSame('<html>ok</html>', $answer['body']);
        $this->assertSame('https://a.example.com/', $answer['url']);
    }

    public function test_a_refused_first_address_is_never_opened(): void
    {
        $this->assertNull($this->get('http://127.0.0.1/'));
        $this->assertNull($this->get('http://example.com:8080/'));
        $this->assertSame([], $this->web->opened);
    }

    public function test_a_redirect_to_a_private_address_is_refused_after_the_first_hop_was_opened(): void
    {
        $this->web->routes['https://a.example.com/'] = ['status' => 302, 'location' => 'http://169.254.169.254/latest/meta-data/'];
        $this->web->routes['http://169.254.169.254/latest/meta-data/'] = ['status' => 200, 'type' => 'text/html', 'body' => 'SECRET'];

        $this->assertNull($this->get('https://a.example.com/'));
        $this->assertSame(['https://a.example.com/'], $this->web->urls(), 'the metadata address was never opened');
    }

    public function test_a_redirect_to_a_name_that_resolves_privately_is_refused(): void
    {
        $this->web->dns['evil.example.com'] = ['10.0.0.8'];
        $this->web->routes['https://a.example.com/'] = ['status' => 301, 'location' => 'https://evil.example.com/x'];
        $this->web->page('https://evil.example.com/x', 'SECRET');

        $this->assertNull($this->get('https://a.example.com/'));
        $this->assertSame(['https://a.example.com/'], $this->web->urls());
    }

    public function test_a_short_link_that_redirects_to_a_secret_address_is_not_opened_by_a_page_fetch(): void
    {
        $this->web->routes['https://s.example.com/abc'] = ['status' => 302, 'location' => 'https://a.example.com/reset-password/xyz?token=1'];
        $this->web->page('https://a.example.com/reset-password/xyz?token=1', 'one-time');

        $this->assertNull((new SafeFetcher($this->web))->get('https://s.example.com/abc', 'text/html', ['text/html'], 1000, 4.0, true));
        $this->assertSame(['https://s.example.com/abc'], $this->web->urls(), 'the secret address was never opened');
    }

    public function test_a_redirect_to_a_signed_address_is_followed_by_a_picture_fetch(): void
    {
        $this->web->routes['https://s.example.com/p'] = ['status' => 302, 'location' => 'https://cdn.example.com/p.png?X-Amz-Signature=abc'];
        $this->web->page('https://cdn.example.com/p.png?X-Amz-Signature=abc', 'png');

        $this->assertNotNull($this->get('https://s.example.com/p'));
    }

    public function test_a_redirect_to_another_scheme_or_port_is_refused(): void
    {
        foreach (['ftp://example.com/', 'file:///etc/passwd', 'gopher://example.com/', 'http://example.com:8080/', 'javascript:alert(1)'] as $location) {
            $this->web->opened = [];
            $this->web->routes['https://a.example.com/'] = ['status' => 302, 'location' => $location];

            $this->assertNull($this->get('https://a.example.com/'), $location);
            $this->assertSame(['https://a.example.com/'], $this->web->urls(), $location);
        }
    }

    public function test_a_chain_of_redirects_is_followed_up_to_the_maximum_and_a_relative_one_is_resolved(): void
    {
        $this->web->routes['https://a.example.com/start'] = ['status' => 301, 'location' => '/one'];
        $this->web->routes['https://a.example.com/one'] = ['status' => 302, 'location' => 'two'];
        $this->web->routes['https://a.example.com/two'] = ['status' => 307, 'location' => '//b.example.com/three'];
        $this->web->page('https://b.example.com/three', 'arrived');

        $answer = $this->get('https://a.example.com/start');

        $this->assertSame('arrived', $answer['body']);
        $this->assertSame('https://b.example.com/three', $answer['url']);
        $this->assertSame(SafeFetcher::MAX_REDIRECTS + 1, count($this->web->opened));
    }

    public function test_more_redirects_than_the_maximum_give_nothing(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->web->routes["https://a.example.com/{$i}"] = ['status' => 302, 'location' => 'https://a.example.com/' . ($i + 1)];
        }
        $this->web->page('https://a.example.com/10', 'too far');

        $this->assertNull($this->get('https://a.example.com/0'));
        $this->assertLessThanOrEqual(SafeFetcher::MAX_REDIRECTS + 1, count($this->web->opened));
    }

    public function test_a_redirect_loop_ends(): void
    {
        $this->web->routes['https://a.example.com/'] = ['status' => 302, 'location' => 'https://a.example.com/'];

        $this->assertNull($this->get('https://a.example.com/'));
    }

    public function test_a_redirect_with_no_location_gives_nothing(): void
    {
        $this->web->routes['https://a.example.com/'] = ['status' => 302];

        $this->assertNull($this->get('https://a.example.com/'));
    }

    public function test_an_error_status_gives_nothing(): void
    {
        foreach ([403, 404, 500, 503] as $status) {
            $this->web->routes['https://a.example.com/'] = ['status' => $status, 'body' => '<html>error</html>'];

            $this->assertNull($this->get('https://a.example.com/'), (string) $status);
        }
    }

    public function test_a_kind_of_answer_nobody_asked_for_gives_nothing(): void
    {
        $this->web->page('https://a.example.com/', 'MZ...', 'application/octet-stream');

        $this->assertNull($this->get('https://a.example.com/'));
    }

    public function test_a_long_body_is_cut_at_the_size_asked_for(): void
    {
        $this->web->page('https://a.example.com/', str_repeat('a', 5000));

        $answer = $this->get('https://a.example.com/');

        $this->assertSame(1000, strlen($answer['body']));
        $this->assertTrue($answer['truncated']);
    }

    public function test_the_connection_goes_to_the_address_that_was_checked_not_to_a_later_answer_of_the_dns(): void
    {
        $this->web->page('https://rebind.example.com/', 'ok');
        $answers = [['93.184.216.34'], ['127.0.0.1']];
        \Modules\Chat\Support\LinkPreview\HostGuard::resolveUsing(function () use (&$answers) {
            return array_shift($answers) ?? ['127.0.0.1'];
        });

        $this->get('https://rebind.example.com/');

        $this->assertSame('93.184.216.34', $this->web->opened[0]['ip'], 'the transport is handed the checked address to connect to');
        $this->assertCount(1, $answers, 'the name was looked up once for the hop, and the second answer was never asked for');
    }

    public function test_the_absolute_form_of_a_link(): void
    {
        $base = 'https://a.example.com/dir/page?x=1';

        $this->assertSame('https://a.example.com/img.png', SafeFetcher::absolute('/img.png', $base));
        $this->assertSame('https://a.example.com/dir/img.png', SafeFetcher::absolute('img.png', $base));
        $this->assertSame('https://cdn.example.com/i.png', SafeFetcher::absolute('//cdn.example.com/i.png', $base));
        $this->assertSame('https://x.example.com/i.png', SafeFetcher::absolute('https://x.example.com/i.png', $base));
        $this->assertSame('https://a.example.com/dir/page?y=2', SafeFetcher::absolute('?y=2', $base));
        $this->assertNull(SafeFetcher::absolute('javascript:alert(1)', $base));
        $this->assertNull(SafeFetcher::absolute('data:image/png;base64,AAAA', $base));
        $this->assertNull(SafeFetcher::absolute('', $base));
        $this->assertNull(SafeFetcher::absolute("/a\r\nb", $base));
    }
}
