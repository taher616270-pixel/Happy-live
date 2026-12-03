<?php

namespace Modules\Chat\Support\LinkPreview;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Support\MediaUrl;

final class LinkPreviews
{
    public const FETCHES_PER_MINUTE = 20;

    public const HTML_BYTES = 512 * 1024;

    public const JSON_BYTES = 64 * 1024;

    public const OK_TTL = 21600;

    public const FAIL_TTL = 900;

    public const QUICK_PAGE_SECONDS = 2.0;

    public const QUICK_IMAGE_SECONDS = 1.2;

    private const TEXT_TYPES = ['message', 'text', ''];

    private const YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtu.be', 'www.youtu.be'];

    private const TAIL = ".,;:!?)]}'\"\u{00BB}\u{203A}\u{060C}\u{061B}\u{061F}";

    public function __construct(private SafeFetcher $fetcher, private PreviewImage $images)
    {
    }

    public static function firstUrl(string $text): ?string
    {
        if (preg_match('~(?<![\w/@.])((?:https?://|www\.)[^\s<>"\x{200B}\x{200E}\x{200F}]+)~iu', $text, $m) !== 1) {
            return null;
        }
        $url = rtrim($m[1], self::TAIL);
        if (stripos($url, 'www.') === 0) {
            $url = 'https://' . $url;
        }
        $url = Clean::url($url);

        return $url === null || self::isAppLink($url) ? null : $url;
    }

    public static function isAppLink(string $url): bool
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        return $path === '/deeplink' || str_starts_with($path, '/deeplink/');
    }

    public static function payload(mixed $stored): ?array
    {
        if (! is_array($stored) || ! isset($stored['url'], $stored['title']) || self::isAppLink((string) $stored['url'])) {
            return null;
        }

        return [
            'url' => (string) $stored['url'],
            'title' => (string) $stored['title'],
            'description' => (string) ($stored['description'] ?? ''),
            'image' => isset($stored['image']) && $stored['image'] !== '' ? MediaUrl::of((string) $stored['image']) : null,
            'domain' => (string) ($stored['domain'] ?? ''),
        ];
    }

    public static function attach(ChatMessage $message, Request $request): ?string
    {
        try {
            if (! LinkPreviewSettings::enabled() || $request->boolean('no_link_preview') || $request->filled('forward_of')
                || $request->hasFile('file') || $request->filled('file') || $request->filled('video_name')
                || ! in_array((string) ($message->type ?? ''), self::TEXT_TYPES, true)
                || ! in_array((string) $request->input('type', ''), self::TEXT_TYPES, true) || $message->message === null) {
                return null;
            }
            $url = self::firstUrl((string) $message->message);
            if ($url === null || SensitiveUrl::looksLikeSecret($url)) {
                return null;
            }
            $known = self::known($url);
            if ($known === false) {
                return $url;
            }
            $message->link_preview = $known;
            $message->link_preview_image = self::imageHash($known);
        } catch (\Throwable $e) {
            Log::warning('The link preview of a message failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }

        return null;
    }

    public static function followEdit(ChatMessage $message, string $newText): ?string
    {
        try {
            $url = LinkPreviewSettings::enabled() ? self::firstUrl($newText) : null;
            if ($url === null || SensitiveUrl::looksLikeSecret($url)) {
                $message->link_preview = null;
                $message->link_preview_image = null;

                return null;
            }
            $kept = is_array($message->link_preview) ? ($message->link_preview['url'] ?? null) : null;
            if ($kept === $url) {
                return null;
            }
            $known = self::known($url);
            $message->link_preview = $known === false ? null : $known;
            $message->link_preview_image = $known === false ? null : self::imageHash($known);

            return $known === false ? $url : null;
        } catch (\Throwable $e) {
            Log::warning('The link preview of an edited message failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);
            $message->link_preview = null;
            $message->link_preview_image = null;

            return null;
        }
    }

    public static function fetchLater(ChatMessage $message): void
    {
        try {
            UpdateMessageLinkPreview::dispatch((int) $message->id, (int) $message->user_id);
        } catch (\Throwable $e) {
            Log::warning('The link preview job could not be queued', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }
    }

    public static function known(string $url): array|null|false
    {
        $cached = Cache::get(self::cacheKey($url));

        return is_array($cached) ? $cached['card'] : false;
    }

    private static function cacheKey(string $url): string
    {
        return 'chat:link-preview:v1:' . sha1($url);
    }

    public static function imageHash(?array $card): ?string
    {
        return is_array($card) && isset($card['image']) && preg_match('~([0-9a-f]{40})\.jpg$~', (string) $card['image'], $m) === 1 ? $m[1] : null;
    }

    public function preview(string $url, int $userId, bool $quick = false): ?array
    {
        if (SensitiveUrl::looksLikeSecret($url) || self::isAppLink($url)) {
            return null;
        }
        $key = self::cacheKey($url);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached['card'];
        }

        $limiter = 'chat-link-preview-fetch:' . $userId;
        if (RateLimiter::tooManyAttempts($limiter, self::FETCHES_PER_MINUTE)) {
            return null;
        }
        RateLimiter::hit($limiter, 60);

        $card = $this->fetch($url, $quick ? self::QUICK_PAGE_SECONDS : SafeFetcher::BUDGET_SECONDS, $quick ? self::QUICK_IMAGE_SECONDS : SafeFetcher::BUDGET_SECONDS);
        if ($card !== null || ! $quick) {
            Cache::put($key, ['card' => $card], $card === null ? self::FAIL_TTL : self::OK_TTL);
        }

        return $card;
    }

    private function fetch(string $url, float $pageSeconds, float $imageSeconds): ?array
    {
        $read = $this->youtube($url, $pageSeconds) ?? $this->page($url, $pageSeconds);
        if ($read === null) {
            return null;
        }
        $image = $read['image'] !== null ? $this->images->store($read['image'], $imageSeconds) : null;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $domain = Clean::text(self::shownHost($host), 120);

        return [
            'url' => $url,
            'title' => $read['title'],
            'description' => $read['description'],
            'image' => $image,
            'domain' => preg_replace('/^www\./', '', $domain) ?? $domain,
        ];
    }

    public static function shownHost(string $ascii): string
    {
        if (! function_exists('idn_to_utf8') || ! str_contains($ascii, 'xn--')) {
            return $ascii;
        }
        $unicode = idn_to_utf8($ascii, 0, INTL_IDNA_VARIANT_UTS46);
        if (! is_string($unicode) || $unicode === '') {
            return $ascii;
        }
        foreach (explode('.', $unicode) as $label) {
            $scripts = [];
            foreach (['Latin', 'Cyrillic', 'Greek', 'Arabic', 'Hebrew', 'Han', 'Hangul', 'Hiragana', 'Katakana', 'Thai', 'Devanagari'] as $script) {
                if (preg_match('/\p{' . $script . '}/u', $label) === 1) {
                    $scripts[] = $script;
                }
            }
            if (count($scripts) > 1 || $scripts === ['Cyrillic'] || $scripts === ['Greek']) {
                return $ascii;
            }
        }

        return $unicode;
    }

    private function page(string $url, float $seconds): ?array
    {
        $answer = $this->fetcher->get($url, 'text/html,application/xhtml+xml;q=0.9', ['text/html', 'application/xhtml+xml'], self::HTML_BYTES, $seconds, true);

        return $answer === null ? null : PageReader::read($answer['body'], $answer['url'], $answer['type']);
    }

    private function youtube(string $url, float $seconds): ?array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! in_array($host, self::YOUTUBE_HOSTS, true)) {
            return null;
        }
        $answer = $this->fetcher->get(
            'https://www.youtube.com/oembed?format=json&url=' . rawurlencode($url),
            'application/json',
            ['application/json', 'text/json'],
            self::JSON_BYTES,
            $seconds,
        );
        $data = $answer === null || $answer['truncated'] ? null : json_decode($answer['body'], true);
        if (! is_array($data)) {
            return null;
        }
        $title = Clean::text(is_string($data['title'] ?? null) ? $data['title'] : null, PageReader::TITLE_MAX);
        if ($title === '') {
            return null;
        }

        return [
            'title' => $title,
            'description' => Clean::text(is_string($data['author_name'] ?? null) ? $data['author_name'] : null, PageReader::DESCRIPTION_MAX),
            'image' => Clean::url(is_string($data['thumbnail_url'] ?? null) ? $data['thumbnail_url'] : null),
        ];
    }
}
