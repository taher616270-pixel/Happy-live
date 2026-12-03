<?php

namespace Modules\Chat\Support\LinkPreview;

final class SafeFetcher
{
    public const MAX_REDIRECTS = 3;

    public const BUDGET_SECONDS = 4.0;

    public function __construct(private ?Transport $transport = null)
    {
        $this->transport ??= new CurlTransport();
    }

    public function get(string $url, string $accept, array $types, int $maxBytes, float $budget = self::BUDGET_SECONDS, bool $refuseSecrets = false): ?array
    {
        $deadline = microtime(true) + min($budget, self::BUDGET_SECONDS);

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $left = $deadline - microtime(true);
            if ($left <= 0.2) {
                return null;
            }
            if ($refuseSecrets && SensitiveUrl::looksLikeSecret($url)) {
                return null;
            }
            $target = HostGuard::check($url);
            if ($target === null) {
                return null;
            }

            $answer = $this->transport->get($target, $accept, $types, $maxBytes, $left);
            if ($answer === null) {
                return null;
            }

            if (in_array($answer['status'], [301, 302, 303, 307, 308], true)) {
                $next = $answer['location'] !== null ? self::absolute($answer['location'], $url) : null;
                if ($next === null) {
                    return null;
                }
                $url = $next;

                continue;
            }

            if ($answer['status'] < 200 || $answer['status'] >= 300) {
                return null;
            }

            return ['url' => $url, 'type' => $answer['type'], 'body' => $answer['body'], 'truncated' => $answer['truncated']];
        }

        return null;
    }

    public static function absolute(string $link, string $base): ?string
    {
        $link = trim($link);
        if ($link === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $link) === 1) {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $link) === 1) {
            return preg_match('#^https?://#i', $link) === 1 ? $link : null;
        }
        $parts = parse_url($base);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($link, '//')) {
            return $parts['scheme'] . ':' . $link;
        }
        if ($link[0] === '/') {
            return $origin . $link;
        }
        $dir = isset($parts['path']) ? preg_replace('#/[^/]*$#', '/', $parts['path']) : '/';
        if ($link[0] === '?') {
            return $origin . ($parts['path'] ?? '/') . $link;
        }

        [$path, $rest] = array_pad(explode('?', $dir . $link, 2), 2, null);
        $kept = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($kept);
            } elseif ($segment !== '.') {
                $kept[] = $segment;
            }
        }
        $path = '/' . ltrim(implode('/', $kept), '/');

        return $origin . $path . ($rest !== null ? '?' . $rest : '');
    }
}
