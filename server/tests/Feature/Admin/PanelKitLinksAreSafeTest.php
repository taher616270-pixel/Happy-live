<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\SafeUrl;
use Tests\TestCase;

/** A link that comes from a user's data ("javascript:alert(1)") must never reach an href of the panel kit: http(s) and relative addresses only. */
class PanelKitLinksAreSafeTest extends TestCase
{
    private const EVIL = ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', "java\tscript:alert(1)", " \njavascript:alert(1)", 'data:text/html,<script>alert(1)</script>', 'vbscript:x', 'file:///etc/passwd'];

    public function test_only_http_and_relative_addresses_pass(): void
    {
        foreach (['https://a.test/x?y=1', 'http://a.test', '/admin/users/1', 'users/1', '?page=2', '#top'] as $ok) {
            $this->assertSame($ok, SafeUrl::of($ok), $ok);
        }
        foreach (self::EVIL as $bad) {
            $this->assertNull(SafeUrl::of($bad), $bad);
        }
        $this->assertNull(SafeUrl::of(null));
        $this->assertNull(SafeUrl::of(''));
    }

    public function test_a_scheme_less_address_to_another_host_does_not_pass(): void
    {
        // "//host/x" and "/\host/x" are read by a browser as an address on another site, with the page's own scheme
        foreach (['//evil.example/x', '//evil.example', '/\\evil.example/x', '\\\\evil.example', "/\t/evil.example", ' //evil.example'] as $bad) {
            $this->assertNull(SafeUrl::of($bad), json_encode($bad));
        }
        foreach (['/admin/gifts', 'admin/gifts', '?page=2', '#top', '/a//b'] as $ok) {
            $this->assertSame($ok, SafeUrl::of($ok), $ok);
        }
    }
}
