<?php

declare(strict_types=1);

namespace Modules\Levels\Contracts;

/**
 * One level of one ladder, as the base sees it: plain data, so a base file reads `->img` or `->exp` without importing
 * the levels feature's model. `type` is the ladder (1 receiver/star, 2 sender/gold, 5 charge...), `exp` the experience
 * the level starts at. Names come as a locale => text map (never one column per language); ask for one
 * with name($locale).
 */
final class LevelTierData
{
    public function __construct(
        public readonly int $id,
        public readonly int $type,
        public readonly int $level,
        public readonly int|float $exp,
        public readonly ?string $img = null,
        /** @var array<string,string> locale => name; blank entries are dropped */
        array $names = [],
    ) {
        $this->names = array_filter($names, fn ($n) => is_string($n) && trim($n) !== '');
    }

    /** @var array<string,string> */
    public readonly array $names;

    /** the name in $locale, else English, else any name there is, else null */
    public function name(string $locale): ?string
    {
        return $this->names[$locale] ?? $this->names['en'] ?? ($this->names === [] ? null : array_values($this->names)[0]);
    }
}
