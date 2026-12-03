<?php

namespace Modules\Chat\Tests\LinkPreview;

use Modules\Chat\Support\LinkPreview\SensitiveUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An address that looks like it carries a secret is never opened; an ordinary one is. */
final class SensitiveUrlTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function secrets(): array
    {
        $uuid = '3f2b8c1e-9d4a-4e7b-8a1c-0f5d6e7a8b9c';
        $urls = [
            'https://a.com/x?token=abc', 'https://a.com/x?access_token=1', 'https://a.com/x?accessToken=1', 'https://a.com/x?authToken=1', 'https://a.com/x?resetToken=1',
            'https://a.com/x?apiKey=1', 'https://a.com/x?API-KEY=1', 'https://a.com/x?auth[token]=1', 'https://a.com/x?sessionid=1', 'https://a.com/x?PHPSESSID=1',
            'https://a.com/x;jsessionid=ABC123', 'https://a.com/x;jsessionid=ABC123?a=1', 'https://a.com/x;sid=1/y',
            'https://www.dropbox.com/scl/fi/abc/f.pdf?rlkey=k3j2h1g&dl=0', 'https://a.com/x?X-Amz-Signature=abc', 'https://a.com/x#access_token=abc&state=1',
            'https://a.com/x?e=a@b.c&h=9f8e', 'https://a.com/x?t=Zk3j9', 'https://a.com/x?k=Zk3j9', 'https://a.com/x?h=9f8e1',
            "https://a.com/invitations/$uuid", "https://a.com/login/$uuid", "https://a.com/some/$uuid/page", "https://a.com/x?id=$uuid",
            'https://a.com/invitations/abc', 'https://a.com/login/abc', 'https://a.com/reset-password/xyz', 'https://a.com/Reset_Password/xyz', 'https://a.com/verify/xyz',
            'https://a.com/m/abcd1234efgh5678ijkl9012mnop3456qrst', 'https://a.com/l/3f2b8c1e9d4a4e7b8a1c0f5d6e7a8b', 'https://a.com/' . str_repeat('ab', 20),
            'https://a.com/x?f=abcd1234efgh5678ijkl9012mnop', 'https://a.com/aB3dE6gH9jK2mN5pQ8sT1vW4yZ7',
        ];

        return array_combine($urls, array_map(fn ($u) => [$u], $urls));
    }

    /** @return array<string, array{string}> */
    public static function ordinary(): array
    {
        $urls = [
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=43s', 'https://youtu.be/dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ?t=1h2m3s',
            'https://youtu.be/dQw4w9WgXcQ?t=90', 'https://news.example.com/2026/11/how-to-cook-rice-in-the-morning-with-spices', 'https://shop.example.com/items?page=2&sort=price',
            'https://en.wikipedia.org/wiki/Rice_(disambiguation)', 'https://www.amazon.com/dp/B08N5WRWNW', 'https://x.com/user/status/1234567890123456789',
            'https://example.com/blog/2026-11-03-launch-day-notes', 'https://example.com/search?q=cats+and+dogs&lang=en', 'https://example.com/a/b/c.html#section-2',
            'https://example.com/downloads/annual_report_2026_final_version_v2.pdf', 'https://example.com/login', 'https://github.com/org/repo/pull/12',
            'https://example.com/how_to_keep_your_account_safe_in_2026_a_guide', 'https://example.com/',
        ];

        return array_combine($urls, array_map(fn ($u) => [$u], $urls));
    }

    #[DataProvider('secrets')]
    public function test_an_address_that_looks_like_a_secret_is_refused(string $url): void
    {
        $this->assertTrue(SensitiveUrl::looksLikeSecret($url), $url);
    }

    #[DataProvider('ordinary')]
    public function test_an_ordinary_address_is_not_refused(string $url): void
    {
        $this->assertFalse(SensitiveUrl::looksLikeSecret($url), $url);
    }
}
