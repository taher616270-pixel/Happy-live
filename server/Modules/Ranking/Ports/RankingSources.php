<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The registry of ranking sections owned by features (K1). The feature registers its source from its provider; the entries live in the
 * class (static), so every instance sees them whether or not the container shares one; flush() is for tests. A section nobody serves is
 * an empty board (what a base without the feature shows).
 */
final class RankingSources
{
    /** @var array<string, RankingSource> */
    private static array $sources = [];

    public function register(RankingSource $source): void
    {
        $section = $source->section();
        if (isset(self::$sources[$section]) && self::$sources[$section]::class !== $source::class) {
            throw new \LogicException("ranking section '{$section}' is already served by " . self::$sources[$section]::class . ' (second registration by ' . $source::class . ')');
        }
        self::$sources[$section] = $source;
    }

    public static function flush(): void
    {
        self::$sources = [];
    }

    /** whether a feature serves this section (the panel shows a board tab only for a section somebody serves) */
    public function serves(string $section): bool
    {
        return isset(self::$sources[$section]);
    }

    /** @param  array<int, array{member: string, score: float}>  $topN */
    public function hydrate(string $section, array $topN): LengthAwarePaginator
    {
        if (isset(self::$sources[$section])) {
            return self::$sources[$section]->hydrate($topN);
        }

        return new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 10, 1, [
            'path' => \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPath(),
        ]);
    }

    public function present(string $section, mixed $rows): mixed
    {
        return isset(self::$sources[$section]) ? self::$sources[$section]->present($rows) : $rows;
    }
}
