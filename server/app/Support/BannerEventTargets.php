<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The kinds of event a banner can open in the app. A feature that has such a page (the weekly star, the charge event, a CP week ...) announces
 * its kind from its provider, so the kind exists exactly while that feature is on; the banners feature offers the announced kinds in its two
 * forms, builds the link of a banner from the kind and knows the name of none of them (the same shape as StripPlaces: nobody announced = no kind,
 * and no event choice in the forms).
 *
 * A banner that holds a kind whose feature is not on any more stays and is served; its link is empty.
 */
final class BannerEventTargets
{
    /** the banner of the carousel strips */
    public const CAROUSEL = 'carousel';

    /** the opening banner */
    public const SPLASH = 'splash';

    /** the link of a banner of this kind is the one typed in the banner itself */
    public const OWN_URL = 'own';

    /** @var array<string, array{owner: string, label: string, surfaces: list<string>, url: string|\Closure|null, pair: bool}> */
    private static array $targets = [];

    /**
     * A feature's provider may boot more than once in a process: the same owner announcing a kind again replaces its own announcement. A kind
     * another owner announced is refused.
     *
     * @param  string  $key  the kind as it is stored on the banner (`event_type`)
     * @param  string  $owner  the slug of the feature that announces it (the one that owns the page the banner opens)
     * @param  string  $label  the translation key of the name the panel shows
     * @param  list<string>  $surfaces  where the kind can be chosen: [self::CAROUSEL], [self::SPLASH] or both
     * @param  string|\Closure|null  $url  self::OWN_URL (the link typed in the banner), a closure that gets the banner and returns its link, or null (no link: the app opens the page itself)
     * @param  bool  $pair  whether the banner carries the two winners of the kind (a pair: names and avatars)
     */
    public static function announce(string $key, string $owner, string $label, array $surfaces = [self::CAROUSEL], string|\Closure|null $url = null, bool $pair = false): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/D', $key) !== 1) {
            throw new \InvalidArgumentException("Banner event kind '{$key}' must match ^[a-z][a-z0-9_]*$");
        }
        if ($surfaces === [] || array_diff($surfaces, [self::CAROUSEL, self::SPLASH]) !== []) {
            throw new \InvalidArgumentException("Banner event kind '{$key}' must be offered in 'carousel' and/or 'splash'");
        }
        if (is_string($url) && $url !== self::OWN_URL) {
            throw new \InvalidArgumentException("Banner event kind '{$key}': the link is OWN_URL, a closure or null");
        }
        if (isset(self::$targets[$key]) && self::$targets[$key]['owner'] !== $owner) {
            throw new \LogicException("Banner event kind '{$key}' is already announced by '" . self::$targets[$key]['owner'] . "' (second announcement by '{$owner}')");
        }

        self::$targets[$key] = ['owner' => $owner, 'label' => $label, 'surfaces' => array_values($surfaces), 'url' => $url, 'pair' => $pair];
    }

    /** @return array<string, string> kind => the translation key of its panel name, of the kinds whose feature is on and that are offered on this surface */
    public static function labelKeys(string $surface): array
    {
        $out = [];
        foreach (self::$targets as $key => $target) {
            if (in_array($surface, $target['surfaces'], true) && FeatureSwitch::ownerOn($target['owner'])) {
                $out[$key] = $target['label'];
            }
        }

        return $out;
    }

    /** the link of a banner of this kind: '' when no feature that is on announced the kind, or the kind has no link */
    public static function urlFor(string $key, object $banner): string
    {
        $target = self::on($key);
        if ($target === null || $target['url'] === null) {
            return '';
        }
        $url = $target['url'] === self::OWN_URL ? ($banner->url ?? null) : ($target['url'])($banner);

        return is_string($url) ? $url : '';
    }

    /** whether a banner of this kind carries the two winners of the kind */
    public static function carriesPair(string $key): bool
    {
        return (self::on($key)['pair'] ?? false) === true;
    }

    public static function flush(): void
    {
        self::$targets = [];
    }

    /** @return array{owner: string, label: string, surfaces: list<string>, url: string|\Closure|null, pair: bool}|null */
    private static function on(string $key): ?array
    {
        $target = self::$targets[$key] ?? null;

        return $target !== null && FeatureSwitch::ownerOn($target['owner']) ? $target : null;
    }
}
