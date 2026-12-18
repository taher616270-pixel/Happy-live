<?php

declare(strict_types=1);

namespace App\Features;

/**
 * What the base offers a feature: a table of components and their levels, and the one place that compares it with what a feature asks for.
 *
 * A feature writes what it needs of the base in `requires` as `base:<component>@<level>` (`base:users@1`, `base:notifier@2`): the lowest level that
 * has everything it uses. A level only ever goes up, and a level includes everything of the levels below it. The change that gives a component a
 * new capability raises its level in LEVELS in the same commit; a feature that uses the new capability then names the new level, and a base that is
 * older refuses it. The installer will not install the feature (feature:install lists the sentence below), and the registry keeps an installed one
 * out of `all()` with the same sentence in `failed()`. Without the table the base skipped every `base:` entry, so the feature installed on an older
 * base and failed the first time it used what that base does not have.
 */
final class BaseCapabilities
{
    /** the form of a base requirement; the level is a whole number from 1 */
    public const PATTERN = '/^base:([a-z][a-z0-9_]{0,30})@([1-9][0-9]{0,2})$/D';

    /**
     * component => the level this base offers.
     *
     *   auth      1  the sign-in methods (LoginMethod, BindsIdentity, AuthMethodRegistry)
     *   notifier  2  1 = Notifier::send and the inbox; 2 = `opts.replace` (a notice that repeats updates the earlier row instead of adding one)
     *   settings  1  the settings store (Setting, SettingsService) and the panel's settings pages
     *   version_payload  3  1 = VersionPayload::register/value/all/nested (a feature adds its part to the cold-start check); 2 = `takeOver` (a key moves to the feature that took it over, whichever provider boots first; the older owner's register is ignored with a warning); 3 = `register(..., public: true)` announces a key for the public answer, a key not announced (and not in VersionPayload::LEGACY_PUBLIC_KEYS) is not sent
     *   boundaries  1  App\Support\Boundaries: today(), startOfDate(), range(), window() (the day from 00:00 GMT, the week from Sunday, the month, with no setting) and the ->atUtcDay() schedule macro
     *   users     1  the users table and the User model with the places a feature extends it through
     *   home      1  App\Support\HomeScreens: a feature registers its home page and the admin chooses among them (a feature guards its registration with class_exists, so it is NOT in `requires`)
     *   features  1  the feature.json contract of 12-02: the `bundles` key (a hidden feature inside the package of the one the market sells). A base without it refuses such a feature.json as an unknown key
     *   stream_engine  1  the parts the voice rooms and the live streams share: the engine port `App\Contracts\StreamEngine` (a server with no engine binds NullStreamEngine), the data channel `App\Support\StreamData` and `App\Jobs\PushStreamDataJob`, the webhook event `App\Events\UtdStreamWebhookReceived`, the gift places port `App\Contracts\GiftRooms` (+ `App\Support\Gifts\GiftRoom`) and the PK port `App\Contracts\StreamPkBattles`
     */
    public const LEVELS = [
        'auth' => 1,
        'notifier' => 2,
        'settings' => 1,
        'users' => 1,
        'version_payload' => 3,
        'home' => 1,
        'boundaries' => 1,
        'features' => 1,
        'stream_engine' => 1,
    ];

    /** @param array<string,int> $levels component => level; a test passes an older base here */
    public function __construct(private readonly array $levels = self::LEVELS)
    {
    }

    /** @return array{0:string,1:int}|null [component, level] of a requirement written `base:<component>@<level>`, null for any other text */
    public static function parse(string $requirement): ?array
    {
        return preg_match(self::PATTERN, $requirement, $m) === 1 ? [$m[1], (int) $m[2]] : null;
    }

    /**
     * Why the way a manifest writes its base requirements cannot be trusted, or null: a `base:` entry of `requires` that is not
     * `base:<component>@<level>`, and a `base:` entry anywhere else (a base component is required or it is not named: it is not optional and it
     * does not conflict). It reads the text only; whether this base offers the level is unmet().
     */
    public static function formProblem(array $manifest): ?string
    {
        foreach ((array) ($manifest['requires'] ?? []) as $r) {
            if (is_string($r) && str_starts_with($r, 'base:') && self::parse($r) === null) {
                return "requires '{$r}' is not a base requirement: write base:<component>@<level>, for example base:users@1";
            }
        }
        foreach (['optional', 'conflicts'] as $k) {
            foreach ((array) ($manifest[$k] ?? []) as $r) {
                if (is_string($r) && str_starts_with($r, 'base:')) {
                    return "{$k} lists '{$r}': a base component can only be required (requires), it is neither optional nor a conflict";
                }
            }
        }

        return null;
    }

    /** the level this base offers of a component, null when it has no such component */
    public function level(string $component): ?int
    {
        return $this->levels[$component] ?? null;
    }

    /**
     * The base requirements of the manifest this base does not meet, in the order the manifest lists them. A requirement that is not written in the
     * right form is formProblem()'s and is not listed here.
     *
     * @return list<array{requirement:string,component:string,need:int,have:int|null}> `have` is null when this base has no such component
     */
    public function unmet(array $manifest): array
    {
        $out = [];
        foreach ((array) ($manifest['requires'] ?? []) as $r) {
            $parsed = is_string($r) ? self::parse($r) : null;
            if ($parsed === null) {
                continue;
            }
            [$component, $need] = $parsed;
            $have = $this->level($component);
            if ($have === null || $have < $need) {
                $out[] = ['requirement' => $r, 'component' => $component, 'need' => $need, 'have' => $have];
            }
        }

        return $out;
    }

    /**
     * One sentence, in the language of the request (the installer's console, the registry's reason), for each unmet requirement of the feature $slug.
     *
     * @return list<string>
     */
    public function problems(array $manifest, string $slug): array
    {
        return array_map(
            fn (array $u): string => $u['have'] === null
                ? self::t('The feature :feature needs :component from the base, and this base has no such component. Update the base first.', $slug, $u)
                : self::t('The feature :feature needs :component at level :need from the base, and this base has level :have. Update the base first.', $slug, $u),
            $this->unmet($manifest),
        );
    }

    /** the sentences of problems() as the one reason a registry keeps for a module, or null when the base meets everything */
    public function problem(array $manifest, string $slug): ?string
    {
        $problems = $this->problems($manifest, $slug);

        return $problems === [] ? null : implode(' ', $problems);
    }

    /** @param array{component:string,need:int,have:int|null} $u */
    private static function t(string $text, string $slug, array $u): string
    {
        $replace = ['feature' => $slug, 'component' => $u['component'], 'need' => (string) $u['need'], 'have' => (string) ($u['have'] ?? 0)];

        // the registry reads manifests at the start of a request and in the console, before the translator may exist: English then
        return self::translatorBooted() ? __($text, $replace) : strtr($text, array_combine(array_map(static fn (string $k) => ':' . $k, array_keys($replace)), $replace));
    }

    private static function translatorBooted(): bool
    {
        try {
            return function_exists('__') && function_exists('app') && app()->bound('translator');
        } catch (\Throwable) {
            return false;
        }
    }
}
