<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * The previous winner of each kind of event, as the home banner / carousel card shows it. An event add-on registers the answer for its own
 * kind from its provider, so the events feature names none of them:
 *
 *   EventSpotlightSources::register('pk_event', 'pk_event', fn (): array => [$avatar, null, '', '']);
 *
 * The closure answers the EventSpotlight port shape: [avatar, avatar of the second member, name, name of the second]. A kind nobody
 * registered (its add-on is not installed) answers the empty card. One kind belongs to one owner; the same owner again replaces quietly.
 */
final class EventSpotlightSources
{
    /** @var array<string, array{owner: string, answer: Closure}> */
    private static array $sources = [];

    /** @param Closure(): array{0: ?string, 1: ?string, 2: string, 3: string} $answer */
    public static function register(string $eventType, string $owner, Closure $answer): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $eventType)) {
            throw new InvalidArgumentException("EventSpotlightSources: '{$eventType}' is not an event kind");
        }
        if (isset(self::$sources[$eventType]) && self::$sources[$eventType]['owner'] !== $owner) {
            throw new LogicException("EventSpotlightSources: '{$eventType}' is already registered by '" . self::$sources[$eventType]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$sources[$eventType] = ['owner' => $owner, 'answer' => $answer];
    }

    /** @return array{0: ?string, 1: ?string, 2: string, 3: string} */
    public static function answer(string $eventType): array
    {
        $source = self::$sources[$eventType] ?? null;

        return $source === null ? [null, null, '', ''] : ($source['answer'])();
    }

    public static function forget(string $eventType, string $owner): void
    {
        if ((self::$sources[$eventType]['owner'] ?? null) === $owner) {
            unset(self::$sources[$eventType]);
        }
    }
}
