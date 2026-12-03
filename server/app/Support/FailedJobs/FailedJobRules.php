<?php

declare(strict_types=1);

namespace App\Support\FailedJobs;

/**
 * Which failed jobs are the only record of something owed (queue:prune-failed-keeping-records keeps them) and which are never replayed
 * (queue:retry-safe refuses them). The base owns the rules for its own jobs (BASE_KEEP, BASE_DENY);
 * a FEATURE registers the rule of each job it owns from its provider:
 *
 *   FailedJobRules::keep(PayOutJob::class, 'still in failed_jobs - ...', '<owner slug>');
 *   FailedJobRules::deny(RewardEveryoneJob::class, 'a replay pays whoever qualifies now ...', '<owner slug>');
 *
 * A feature that is not on the server has no job in failed_jobs, so it has nothing to keep; the base's own are kept whatever
 * is installed. The wording is part of the contract: it is what the CRITICAL log line and the refusal say.
 */
final class FailedJobRules
{
    /** Job class => what its kept rows are ("{count} failed {ShortName} " is prefixed). The base's own jobs; a job whose class is not
     *  loaded when its feature is off is named by a string, so the prune keeps its rows whatever is installed. */
    public const BASE_KEEP = [];

    /** Job class => why it is never re-queued, whatever the flags. The base's own jobs that a replay would run twice. */
    public const BASE_DENY = [];

    /** @var array<string, array{meaning: string, owner: string}> */
    private static array $keep = [];

    /** @var array<string, array{reason: string, owner: string}> */
    private static array $deny = [];

    public static function keep(string $class, string $meaning, string $owner): void
    {
        $class = self::name($class, $meaning);
        self::claim(self::$keep, $class, $owner, 'keep');
        if (array_key_exists($class, self::BASE_KEEP)) {
            throw new \LogicException("FailedJobRules: {$class} is a base job, its rule is the base's");
        }
        self::$keep[$class] = ['meaning' => $meaning, 'owner' => $owner];
    }

    public static function deny(string $class, string $reason, string $owner): void
    {
        $class = self::name($class, $reason);
        self::claim(self::$deny, $class, $owner, 'deny');
        self::$deny[$class] = ['reason' => $reason, 'owner' => $owner];
    }

    /** @return array<string, string> job class => meaning, the base's first */
    public static function kept(): array
    {
        return self::BASE_KEEP + array_map(fn (array $r) => $r['meaning'], self::$keep);
    }

    /** @return array<string, string> job class => why it is never re-queued, the base's first; never empty (BASE_DENY), which the retry command relies on */
    public static function denied(): array
    {
        return self::BASE_DENY + array_map(fn (array $r) => $r['reason'], self::$deny);
    }

    public static function flush(): void
    {
        self::$keep = [];
        self::$deny = [];
    }

    private static function name(string $class, string $text): string
    {
        if (! preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)+$/D', $class) || trim($text) === '') {
            throw new \InvalidArgumentException("FailedJobRules: '{$class}' needs a fully qualified class name and a wording");
        }

        return ltrim($class, '\\');
    }

    /** @param array<string, array{owner: string}> $list */
    private static function claim(array $list, string $class, string $owner, string $what): void
    {
        if (isset($list[$class]) && $list[$class]['owner'] !== $owner) {
            throw new \LogicException("FailedJobRules: {$class} is already in '{$what}' by '{$list[$class]['owner']}' (second registration by '{$owner}')");
        }
    }
}
