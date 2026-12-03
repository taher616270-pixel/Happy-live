<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * "May this person reach that one?": the places where the base lets a feature say no, without the base knowing the feature.
 *
 * The base names a CONTEXT where it opens a door (`profile.view`: a viewer opens a user's profile). A feature may also ask the gates for a context of its own. A feature that restricts that door registers its gate for the context from its provider; the base asks every
 * gate that is registered and denies if one denies. A server without the feature has no gate registered and the door stays open.
 *
 * A gate is Closure(int $actor, int $target): bool and answers true to DENY. A gate that throws denies too (fail closed).
 */
final class AccessGates
{
    /** @var array<string,array<string,Closure>> context => owner => gate */
    private static array $gates = [];

    public static function register(string $owner, string $context, Closure $gate): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/D', $context)) {
            throw new \InvalidArgumentException("not an access context: {$context}");
        }
        self::$gates[$context][$owner] = $gate;
    }

    /** true when any registered gate of $context says the actor may not reach the target */
    public static function denies(string $context, int $actor, int $target): bool
    {
        foreach (self::$gates[$context] ?? [] as $gate) {
            try {
                if ($gate($actor, $target)) {
                    return true;
                }
            } catch (\Throwable $e) {
                report($e);

                return true;
            }
        }

        return false;
    }

    /** @return list<string> the owners with a gate on $context (for the tests and the panel) */
    public static function owners(string $context): array
    {
        return array_keys(self::$gates[$context] ?? []);
    }

    /** test seam: forget every gate */
    public static function flush(): void
    {
        self::$gates = [];
    }
}
