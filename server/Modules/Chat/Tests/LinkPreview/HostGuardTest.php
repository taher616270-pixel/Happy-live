<?php

namespace Modules\Chat\Tests\LinkPreview;

use Modules\Chat\Support\LinkPreview\HostGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every way the server could be told to open an address it must not: each refusal of the guard, named. */
final class HostGuardTest extends TestCase
{
    protected function tearDown(): void
    {
        HostGuard::resolveUsing(null);
        parent::tearDown();
    }

    private function publicDns(): void
    {
        HostGuard::resolveUsing(fn (string $host) => ['93.184.216.34']);
    }

    public static function refusedAddresses(): array
    {
        return [
            'ftp' => ['ftp://example.com/file'],
            'file' => ['file:///etc/passwd'],
            'gopher' => ['gopher://example.com/'],
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,hi'],
            'no scheme' => ['//example.com/x'],
            'port 8080' => ['http://example.com:8080/'],
            'port 22' => ['http://example.com:22/'],
            'port 3306' => ['https://example.com:3306/'],
            'port 6379' => ['http://example.com:6379/'],
            'user name' => ['http://user@example.com/'],
            'user and password' => ['http://user:pass@example.com/'],
            'a user name that hides the host' => ['http://example.com@127.0.0.1/'],
            'a space' => ['http://exa mple.com/'],
            'a dot at the end of the name' => ['http://example.com./x'],
            'a dot at the end with a port' => ['http://example.com.:80/'],
            'two dots at the end' => ['http://example.com../'],
            'a dot at the end of an address' => ['http://1.1.1.1./'],
            'a backslash' => ['http://example.com\\@127.0.0.1/'],
            'a line break' => ["http://example.com/\r\nHost: x"],
            'localhost' => ['http://localhost/'],
            'a subdomain of localhost' => ['http://admin.localhost/'],
            'loopback' => ['http://127.0.0.1/'],
            'loopback shorthand' => ['http://127.1/'],
            'loopback in decimal' => ['http://2130706433/'],
            'loopback in hex' => ['http://0x7f000001/'],
            'loopback in octal' => ['http://017700000001/'],
            'loopback in dotted hex' => ['http://0x7f.0.0.1/'],
            'this network' => ['http://0.0.0.0/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'ipv6 unspecified' => ['http://[::]/'],
            'class A private' => ['http://10.0.0.5/'],
            'class B private' => ['http://172.16.0.1/'],
            'class B private upper edge' => ['http://172.31.255.255/'],
            'class C private' => ['http://192.168.1.1/'],
            'metadata address' => ['http://169.254.169.254/latest/meta-data/'],
            'link local' => ['http://169.254.1.1/'],
            'shared carrier space' => ['http://100.64.0.1/'],
            'benchmark range' => ['http://198.18.0.1/'],
            'documentation range' => ['http://192.0.2.1/'],
            'multicast' => ['http://224.0.0.1/'],
            'reserved' => ['http://240.0.0.1/'],
            'broadcast' => ['http://255.255.255.255/'],
            'ipv4 mapped loopback' => ['http://[::ffff:127.0.0.1]/'],
            'ipv4 mapped metadata in hex' => ['http://[::ffff:a9fe:a9fe]/'],
            'nat64 of loopback' => ['http://[64:ff9b::7f00:1]/'],
            '6to4 of a private address' => ['http://[2002:c0a8:0101::1]/'],
            'ipv6 unique local' => ['http://[fd00::1]/'],
            'ipv6 link local' => ['http://[fe80::1]/'],
            'ipv6 multicast' => ['http://[ff02::1]/'],
            'ipv6 documentation' => ['http://[2001:db8::1]/'],
            'metadata name' => ['http://metadata.google.internal/computeMetadata/v1/'],
            'a .local name' => ['http://printer.local/'],
            'a name with no dot' => ['http://intranet/'],
            'an empty host' => ['http:///path'],
        ];
    }

    #[DataProvider('refusedAddresses')]
    public function test_the_address_is_refused(string $url): void
    {
        $this->publicDns();

        $this->assertNull(HostGuard::check($url), $url);
    }

    public function test_a_name_that_resolves_to_a_private_address_is_refused(): void
    {
        foreach (['127.0.0.1', '10.1.2.3', '169.254.169.254', '::1', 'fd12::1', '::ffff:10.0.0.1'] as $ip) {
            HostGuard::resolveUsing(fn () => [$ip]);
            $this->assertNull(HostGuard::check('https://innocent.example.com/'), $ip);
        }
    }

    public function test_one_private_answer_among_public_ones_refuses_the_name(): void
    {
        HostGuard::resolveUsing(fn () => ['93.184.216.34', '10.0.0.1']);

        $this->assertNull(HostGuard::check('https://split.example.com/'));
    }

    public function test_a_name_that_does_not_resolve_is_refused(): void
    {
        HostGuard::resolveUsing(fn () => []);

        $this->assertNull(HostGuard::check('https://no-such-host.example.com/'));
    }

    public function test_an_address_longer_than_2048_characters_is_refused(): void
    {
        $this->publicDns();

        $this->assertNull(HostGuard::check('https://example.com/' . str_repeat('a', 2100)));
    }

    public function test_a_public_name_is_accepted_and_the_connection_is_pinned_to_the_address_that_was_checked(): void
    {
        HostGuard::resolveUsing(fn () => ['93.184.216.34']);

        $target = HostGuard::check('https://example.com/page?q=1');

        $this->assertNotNull($target);
        $this->assertSame('93.184.216.34', $target->ip);
        $this->assertSame('example.com', $target->host);
        $this->assertSame(443, $target->port);
        $this->assertFalse($target->literal);
        $this->assertSame(80, HostGuard::check('http://example.com/')->port);
        $this->assertSame(80, HostGuard::check('http://example.com:80/')->port);
        $this->assertSame(443, HostGuard::check('https://example.com:443/')->port);
    }

    public function test_a_public_address_literal_is_accepted_and_a_name_prefers_its_ipv4_answer(): void
    {
        $this->assertSame('93.184.216.34', HostGuard::check('http://93.184.216.34/')->ip);
        $this->assertSame('2606:4700:4700::1111', HostGuard::check('https://[2606:4700:4700::1111]/')->ip);

        HostGuard::resolveUsing(fn () => ['2606:4700:4700::1111', '93.184.216.34']);
        $this->assertSame('93.184.216.34', HostGuard::check('https://both.example.com/')->ip);
    }

    public function test_an_international_name_is_looked_up_in_its_ascii_form(): void
    {
        $asked = [];
        HostGuard::resolveUsing(function (string $host) use (&$asked) {
            $asked[] = $host;

            return ['93.184.216.34'];
        });

        $this->assertNotNull(HostGuard::check('https://مثال.إختبار/'));
        $this->assertStringStartsWith('xn--', $asked[0]);
    }

    public function test_the_public_ranges_next_to_the_private_ones_are_not_refused(): void
    {
        foreach (['172.15.255.255', '172.32.0.1', '100.63.255.255', '100.128.0.1', '198.17.255.255', '198.20.0.1', '11.0.0.1', '9.255.255.255', '8.8.8.8', '1.1.1.1'] as $ip) {
            $this->assertTrue(HostGuard::isPublic($ip), $ip);
        }
    }
}
