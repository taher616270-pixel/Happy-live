<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;

/**
 * The links an admin notification's stored `preview_url` key can turn into: a feature registers the key it writes with its notifications
 * and how that key becomes a url (the base names none). A key nobody registered (the feature was removed after the notification was
 * written) resolves to nothing, and the screen shows the stored text as it is.
 *
 *   AdminNotificationLinks::register('item_shown', 'owner', fn (array $data): string => route('...', ['itemNotification' => $data['item_id'] ?? null]));
 */
final class AdminNotificationLinks
{
    /** @var array<string,array{owner:string,url:Closure}> */
    private static array $links = [];

    public static function register(string $key, string $owner, Closure $url): void
    {
        if (isset(self::$links[$key]) && self::$links[$key]['owner'] !== $owner) {
            throw new \LogicException("admin notification link '{$key}' is already registered by '" . self::$links[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$links[$key] = ['owner' => $owner, 'url' => $url];
    }

    /** the link a stored key stands for (an object with url(array $data): string), null when nobody registered it */
    public static function tryFrom(mixed $key): ?object
    {
        $url = is_string($key) ? (self::$links[$key]['url'] ?? null) : null;

        return $url === null ? null : new class($url) {
            public function __construct(private readonly Closure $url)
            {
            }

            public function url(array $data = []): string
            {
                return ($this->url)($data);
            }
        };
    }

    /** tests only */
    public static function flush(): void
    {
        self::$links = [];
    }
}
