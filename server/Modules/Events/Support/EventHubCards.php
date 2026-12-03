<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * The cards of the app's events tab. Each kind of event registers its own card from its provider, so the events feature names none of
 * them (a kind whose add-on is not installed, or whose feature is off, has no card):
 *
 *   EventHubCards::register('weekly_star', 'weekly_star', 10, 'eventweeklystar::hub.title', 'eventweeklystar::hub.subtitle',
 *       fn (): ?array => EventHubWindows::weeklyStars('weekly_star'));
 *
 * The closure answers the window of the event the card stands for: ['starts_at' => Carbon, 'ends_at' => Carbon], or null (no event
 * to show). The kind is also the type of the general_roles row whose url is the address of the event's page. One kind belongs to one
 * owner; the same owner again replaces quietly.
 */
final class EventHubCards
{
    /** @var array<string, array{owner: string, order: int, title: string, subtitle: ?string, window: Closure}> */
    private static array $cards = [];

    /** @param Closure(): ?array{starts_at: \Carbon\CarbonInterface, ends_at: \Carbon\CarbonInterface} $window */
    public static function register(string $type, string $owner, int $order, string $titleKey, ?string $subtitleKey, Closure $window): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $type)) {
            throw new InvalidArgumentException("EventHubCards: '{$type}' is not an event kind");
        }
        if (isset(self::$cards[$type]) && self::$cards[$type]['owner'] !== $owner) {
            throw new LogicException("EventHubCards: '{$type}' is already registered by '" . self::$cards[$type]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$cards[$type] = ['owner' => $owner, 'order' => $order, 'title' => $titleKey, 'subtitle' => $subtitleKey, 'window' => $window];
    }

    /** @return array<string, array{owner: string, order: int, title: string, subtitle: ?string, window: Closure}> */
    public static function all(): array
    {
        return self::$cards;
    }

    public static function forget(string $type, string $owner): void
    {
        if ((self::$cards[$type]['owner'] ?? null) === $owner) {
            unset(self::$cards[$type]);
        }
    }
}
