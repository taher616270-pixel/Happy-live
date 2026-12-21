<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Studios;

/**
 * Every games studio of this package, by the code its games carry. A new provider is one entry here and one adapter
 * class (Studio).
 */
final class StudioRegistry
{
    /** @var array<string,class-string<Studio>> */
    private const ADAPTERS = [
        LeaderCcStudio::CODE => LeaderCcStudio::class,
        'wave' => WaveStudio::class,
    ];

    public static function get(string $code): ?Studio
    {
        $class = self::ADAPTERS[$code] ?? null;

        return $class === null ? null : new $class();
    }

    /** @return list<Studio> the studios that were ever switched on, by number */
    public static function numbered(): array
    {
        $studios = [];
        foreach (array_keys(self::ADAPTERS) as $code) {
            $studio = self::get($code);
            if ($studio !== null && $studio->number() !== null) {
                $studios[] = $studio;
            }
        }
        usort($studios, fn (Studio $a, Studio $b) => $a->number() <=> $b->number());

        return $studios;
    }

    /** @return list<Studio> the studios open now */
    public static function open(): array
    {
        return array_values(array_filter(self::numbered(), fn (Studio $s) => $s->isOpen()));
    }

    /**
     * The codes of the closed studios, whose games are not offered. A first studio that was never switched on has no
     * number and is not counted as closed.
     */
    public static function closedCodes(): array
    {
        $closed = [];
        foreach (array_keys(self::ADAPTERS) as $code) {
            $studio = self::get($code);
            if ($studio === null || $studio->isOpen()) {
                continue;
            }
            if ($code === LeaderCcStudio::CODE && $studio->number() === null) {
                continue;
            }
            $closed[] = $code;
        }

        return $closed;
    }

    /** The name a player and an admin see: «Games studio N», translated. */
    public static function title(string $code): string
    {
        $number = self::get($code)?->number();

        return $number === null ? __('Games studio') : __('Games studio :n', ['n' => $number]);
    }
}
