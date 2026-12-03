<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The list pages whose app screen has a strip of banners on top. A feature that owns such a page announces it from its provider, so the place
 * exists exactly while that feature is installed; the banners feature offers the announced places in its panel and serves them, and knows
 * the name of no page (the same shape as HomeTabs: nobody announced = no place).
 */
final class StripPlaces
{
    /** @var array<string, array{owner: string, label: string, country: bool}> */
    private static array $places = [];

    /**
     * A feature's provider may boot more than once in a process: the same owner announcing a place again replaces its own announcement. A
     * place another owner announced, or a second country place, is refused.
     *
     * @param  string  $id  the place as the app asks for it (`display_at`) and as a banner is stored for it
     * @param  string  $owner  the slug of the feature that announces it (the one that owns the page)
     * @param  string  $label  the translation key of the name the panel shows
     * @param  bool  $country  whether this is where the banners of a country manager are shown (at most one place says so)
     */
    public static function announce(string $id, string $owner, string $label, bool $country = false): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/D', $id) !== 1) {
            throw new \InvalidArgumentException("Strip place id '{$id}' must match ^[a-z][a-z0-9_]*$");
        }
        if (isset(self::$places[$id]) && self::$places[$id]['owner'] !== $owner) {
            throw new \LogicException("Strip place '{$id}' is already announced by '" . self::$places[$id]['owner'] . "' (second announcement by '{$owner}')");
        }
        if ($country && ($taken = self::countryPlace()) !== null && $taken !== $id) {
            throw new \LogicException("Strip place '{$taken}' of '" . self::$places[$taken]['owner'] . "' already says it is the country one (second announcement by '{$id}' of '{$owner}')");
        }

        self::$places[$id] = ['owner' => $owner, 'label' => $label, 'country' => $country];
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::$places);
    }

    /** @return array<string, string> place => its panel name */
    public static function labels(): array
    {
        return array_map(fn (array $place): string => __($place['label']), self::$places);
    }

    /** the place a country manager's banner is shown in; null when no announced place says so */
    public static function countryPlace(): ?string
    {
        foreach (self::$places as $id => $place) {
            if ($place['country']) {
                return $id;
            }
        }

        return null;
    }

    public static function flush(): void
    {
        self::$places = [];
    }
}
