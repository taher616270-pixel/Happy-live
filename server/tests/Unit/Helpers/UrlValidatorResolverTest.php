<?php

namespace Tests\Unit\Helpers;

use App\Contracts\HostResolver;
use App\Helpers\UrlValidator;
use App\Support\Network\DnsHostResolver;
use Tests\TestCase;

class UrlValidatorResolverTest extends TestCase
{
    private function resolveEverythingTo(?string $ip): void
    {
        $this->app->instance(HostResolver::class, new class($ip) implements HostResolver {
            public function __construct(private ?string $ip) {}

            public function resolve(string $host): ?string
            {
                return $this->ip;
            }
        });
    }

    /** @return array<string, array{string}> */
    public static function localAddresses(): array
    {
        return [
            'loopback v4' => ['127.0.0.1'],
            'private 10.x' => ['10.1.2.3'],
            'private 172.16' => ['172.16.5.5'],
            'private 192.168' => ['192.168.1.10'],
            'metadata link-local' => ['169.254.169.254'],
            'this network' => ['0.0.0.0'],
            'loopback v6' => ['::1'],
            'link-local v6' => ['fe80::1'],
            'unique local v6' => ['fd00::1'],
        ];
    }

    /** @dataProvider localAddresses */
    public function test_a_host_resolving_to_a_local_address_is_rejected_before_any_request(string $ip): void
    {
        $this->resolveEverythingTo($ip);

        $result = UrlValidator::validateUrl('https://cdn.example.test/a.png');

        $this->assertFalse($result['valid'], "$ip must be rejected");
        $this->assertSame(__('URL resolves to a private or reserved IP address'), $result['error']);
    }

    public function test_a_host_resolving_to_a_public_address_passes_without_the_network(): void
    {
        $this->resolveEverythingTo('93.184.216.34');

        $result = UrlValidator::validateUrl('https://cdn.example.test/a.png');

        $this->assertTrue($result['valid']);
        $this->assertSame('https://cdn.example.test/a.png', $result['url']);
    }

    public function test_a_host_that_does_not_resolve_is_rejected(): void
    {
        $this->resolveEverythingTo(null);

        $result = UrlValidator::validateUrl('https://cdn.example.test/a.png');

        $this->assertFalse($result['valid']);
        $this->assertSame(__('Unable to resolve URL hostname'), $result['error']);
    }

    public function test_the_default_resolver_without_a_fake_is_the_dns_one(): void
    {
        $this->assertInstanceOf(DnsHostResolver::class, $this->app->make(HostResolver::class));
    }

    public function test_outside_tests_a_resolver_bound_by_a_feature_is_ignored(): void
    {
        $this->resolveEverythingTo('8.8.8.8');
        $this->app['env'] = 'production';

        $result = UrlValidator::validateUrl('http://127.0.0.1/a.png');

        $this->assertFalse($result['valid'], 'a feature binding must not make a loopback URL pass');
        $this->assertSame(__('URL resolves to a private or reserved IP address'), $result['error']);
    }

    public function test_the_dns_resolver_returns_a_literal_ip_as_it_is(): void
    {
        $resolver = new DnsHostResolver();

        $this->assertSame('93.184.216.34', $resolver->resolve('93.184.216.34'));
        $this->assertSame('::1', $resolver->resolve('::1'));
    }

    public function test_the_dns_resolver_returns_null_for_a_name_that_does_not_resolve(): void
    {
        // .invalid is reserved by RFC 6761: it never resolves
        $this->assertNull((new DnsHostResolver())->resolve('nothing.invalid'));
    }
}
