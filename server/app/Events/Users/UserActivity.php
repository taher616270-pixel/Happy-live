<?php

declare(strict_types=1);

namespace App\Events\Users;

/**
 * PORT-EV1 (base.user_activity): a user DID one of the things a feature may want to count. A counting feature (a daily counter, a
 * future counter or event) listens to it; it never names the code that raised it.
 *
 * `kind` is a REGISTERED kind (the feature that raises it declares it with registerKind). `scope` narrows the kind and
 * is null when it has none. `subject` is the thing it happened to, as a string, so a counter can count each thing once; null
 * when the activity has none. `session` is the key of ONE occurrence of a lasting activity (a live session), same shape as subject: a
 * listener that adds up `amount` uses it so the same session raised twice counts once. `amount` is how many times, at least 1 (1 for every raise today; a profile upload raises it once
 *  per image). The words are the ones the panel's daily-task form already uses, so a task row matches an event without a table.
 *
 * Raised once per SUCCESS, after the action committed (immediately when there is no transaction); a refused or failed action
 * raises nothing. It counts every success: "once per space" or "once a day" is the counting feature's rule, not the event's.
 * dispatchAfterCommit() builds, validates and dispatches INSIDE App\Support\AfterCommit::guarded: a wrong payload or a listener
 * that throws is logged and swallowed, so it can never fail the user's action. The payload is a hint, never a value to trust.
 */
final class UserActivity
{
    private const KIND_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)?$/';
    private const WORD_PATTERN = '/^[A-Za-z0-9_.:-]{1,64}$/';

    /** @var array<string, string> kind => the label the panel shows for it (the feature that raises it adds it with registerKind) */
    private static array $kinds = [];

    /** @var array<string, string> kind => the owner that declared it (a feature slug) */
    private static array $owners = [];

    /**
     * A feature declares an activity of its own (id like `<feature>.<event>`) so the panel lets an admin make a task of it.
     * Call it from the feature's provider boot(), with its own slug as $owner; it needs nothing from any feature that counts it.
     * A kind another owner declared with another label is a LogicException at boot (with the same label, two features may raise
     * the same kind); the same owner again (a provider booting twice in one process) replaces quietly.
     */
    public static function registerKind(string $kind, string $label, string $owner): void
    {
        if (! preg_match(self::KIND_PATTERN, $kind)) {
            throw new \InvalidArgumentException("UserActivity kind '{$kind}' must be snake_case, optionally '<slug>.<id>'");
        }
        $taken = self::$owners[$kind] ?? null;
        if ($taken !== null && $taken !== $owner && (self::$kinds[$kind] ?? null) === $label) {
            return;
        }
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("UserActivity kind '{$kind}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }

        self::$kinds[$kind] = $label;
        self::$owners[$kind] = $owner;
    }

    /** @return array<string, string> */
    public static function kinds(): array
    {
        return self::$kinds;
    }

    public function __construct(
        public readonly int $userId,
        public readonly string $kind,
        public readonly ?string $scope = null,
        public readonly int $amount = 1,
        public readonly ?string $subject = null,
        public readonly ?string $session = null,
    ) {
        if (! isset(self::$kinds[$kind])) {
            throw new \InvalidArgumentException("UserActivity kind '{$kind}' is not registered");
        }
        if ($amount < 1) {
            throw new \InvalidArgumentException('UserActivity amount must be at least 1');
        }
        if ($scope !== null && (strlen($scope) > 64 || ! preg_match(self::KIND_PATTERN, $scope))) {
            throw new \InvalidArgumentException('UserActivity scope must be snake_case, at most 64 characters');
        }
        if ($subject !== null && ! preg_match(self::WORD_PATTERN, $subject)) {
            throw new \InvalidArgumentException('UserActivity subject must be 1-64 characters of letters, digits and _.:-');
        }
        if ($session !== null && ! preg_match(self::WORD_PATTERN, $session)) {
            throw new \InvalidArgumentException('UserActivity session must be 1-64 characters of letters, digits and _.:-');
        }
    }

    /** The one way the base raises it. */
    public static function dispatchAfterCommit(int $userId, string $kind, ?string $scope = null, int $amount = 1, ?string $subject = null, ?string $session = null): void
    {
        \App\Support\AfterCommit::guarded(function () use ($userId, $kind, $scope, $amount, $subject, $session) {
            try {
                $event = new self($userId, $kind, $scope, $amount, $subject, $session);
            } catch (\InvalidArgumentException $e) {
                \Log::error('UserActivity dropped: ' . $e->getMessage(), ['user_id' => $userId, 'kind' => $kind]);

                return;
            }
            event($event);
        }, 'UserActivity listener failed after commit', ['user_id' => $userId, 'kind' => $kind]);
    }
}
