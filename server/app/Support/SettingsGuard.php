<?php

namespace App\Support;

use App\Models\Setting;

/**
 * PORT-P9 - the one place the base asks "may these settings be written?" without knowing which feature answers.
 *
 * The savers (SettingsController, Admin\SettingController, Setting, SettingsService) never name a feature's classes, so a base
 * without features can still save a colour. A feature registers one
 * SettingsGuardRule from its provider; the savers call the same four questions whatever is registered:
 *
 *   $data = SettingsGuard::normalize($data);                 // aliases and untouched boxes
 *   if ($message = SettingsGuard::refusal($data)) { ... }    // refuse the whole save, write nothing
 *   SettingsGuard::activationRefusals($data)                 // a switch turned on without what it needs
 *   SettingsGuard::keepsStoredOnBlank($key, $value)          // SettingsService::set drops the blank write
 *   SettingsGuard::saving($setting)                          // Setting::saving, for every writer
 *
 * Rules run in registration order; normalize() feeds each rule the previous rule's output; the first refusal wins;
 * activation refusals are the concatenation. With no rule registered everything passes and nothing is dropped.
 */
final class SettingsGuard
{
    /**
     * Secrets that belong to the base (the realtime service): protected here whatever is registered, so a base installed
     * with no feature still never wipes them with a blank write and still keeps them out of the generic settings writers.
     * A feature's own secrets are declared with secrets().
     */
    public const BASE_SECRETS = ['pusher_secret', 'pusher_encryption_master_key'];

    /**
     * The only spellings of a settings key. settings.key is utf8mb4_unicode_ci: an accented letter, a fullwidth letter, a
     * zero-width space, a trailing space or an UPPER-case letter all compare EQUAL to the plain key in MySQL, so a write under
     * that spelling updates the original row (a secret key) while every PHP check on the key text sees a different string.
     * A key outside this pattern is refused by every writer; inside it, PHP lower-casing and the collation agree.
     */
    public const KEY_PATTERN = '/^[A-Za-z0-9_.\-]{1,100}$/D';

    /** What an untouched secret box posts (components/panel/secret-input): "unchanged", never a value. */
    public const SECRET_PLACEHOLDER = '••••••••••••';

    /** @var array<string, SettingsGuardRule> */
    private static array $rules = [];

    /**
     * A slug is taken by one rule class. Registering the same class again replaces it (a provider that boots twice in one
     * process); another class on a taken slug is a boot error, never a silent override.
     */
    public static function register(string $slug, SettingsGuardRule $rule): void
    {
        if (isset(self::$rules[$slug]) && get_class($rule) !== get_class(self::$rules[$slug])) {
            throw new \LogicException("Settings guard '{$slug}' is already registered by " . get_class(self::$rules[$slug]) . ' (second registration by ' . get_class($rule) . ')');
        }

        self::$rules[$slug] = $rule;
    }

    /** @var array<string, \Closure(array<string, mixed>): void> owner => hook */
    private static array $onSave = [];

    /** @var array<string, list<string>> owner => keys the generic savers judge by their exact text */
    private static array $judged = [];

    /** @var array<string, list<string>> owner => secret keys a feature declared */
    private static array $secrets = [];

    /**
     * A feature declares the settings keys of its own that hold a secret: a blank write keeps the stored value and the generic
     * settings writers strip them. Call it from the provider's register(): reads of a key may come before any provider boots.
     *
     * @param list<string> $keys
     */
    public static function secrets(string $owner, array $keys): void
    {
        self::$secrets[$owner] = array_values(array_map('strtolower', $keys));
        // one list of secrets for the whole base (the vault, the logs, the flash): what a feature names here is named there
        \App\Support\Secrets\SecretKeys::declare($owner, $keys);
    }

    /** @return list<string> the base's own secrets plus what the installed features declared */
    public static function secretKeys(): array
    {
        return array_values(array_unique(array_merge(self::BASE_SECRETS, \App\Support\Secrets\SecretKeys::manifestKeys(), ...array_values(self::$secrets))));
    }

    /**
     * A feature declares the keys of its own that the generic savers still inspect by their exact text (a rate check, a period
     * check, a dead-key unset): an other-case spelling must be read as the key itself.
     *
     * @param list<string> $keys
     */
    public static function judgeKeys(string $owner, array $keys): void
    {
        self::$judged[$owner] = array_values(array_map('strtolower', $keys));
    }

    /**
     * A feature's work that belongs to "the generic settings page was saved": it runs once per save, with the posted data, at
     * the place the saver used to do it itself (after the refusals, before the first row is written). One hook per owner; the
     * same owner again replaces it. A hook that throws stops the save, as the inline code did.
     *
     * @param \Closure(array<string, mixed>): void $hook
     */
    public static function onSave(string $owner, \Closure $hook): void
    {
        self::$onSave[$owner] = $hook;
    }

    /** @param array<string, mixed> $data */
    public static function runOnSave(array $data): void
    {
        foreach (self::$onSave as $hook) {
            $hook($data);
        }
    }

    /** @return list<string> who registered, for the boot report and the tests */
    public static function registered(): array
    {
        return array_keys(self::$rules);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        foreach (self::$rules as $rule) {
            $data = $rule->normalize($data);
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data  normalized */
    public static function refusal(array $data): ?string
    {
        foreach (self::$rules as $rule) {
            if (($message = $rule->refusal($data)) !== null) {
                return $message;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data  normalized
     * @return list<array{field: string, message: string, toast: bool}>
     */
    public static function activationRefusals(array $data): array
    {
        $all = [];
        foreach (self::$rules as $rule) {
            array_push($all, ...$rule->activationRefusals($data));
        }

        return $all;
    }

    public static function isValidKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /** @throws \InvalidArgumentException the key text is never put in the message (it may be anything) */
    public static function assertValidKey(string $key): void
    {
        if (! self::isValidKey($key)) {
            throw new \InvalidArgumentException('A settings key may only use letters, digits, underscore, dot and dash (max 100).');
        }
    }

    /**
     * The check for a key a WRITER names. A valid key passes. An invalid one passes only when a row with exactly those bytes
     * already exists (an old row: refusing it would make the row impossible to save), never a spelling the collation merely
     * folds onto another row.
     *
     * @throws \InvalidArgumentException
     */
    public static function assertWritableKey(string $key): void
    {
        if (self::isValidKey($key)) {
            return;
        }

        if ($key !== '' && Setting::query()->whereRaw('BINARY `key` = ?', [$key])->exists()) {
            return;
        }

        self::assertValidKey($key);
    }

    /** The spelling the row is stored under (the collation is case-blind: STOP_SOMETHING finds stop_something), else as given. */
    public static function storedKey(string $key): string
    {
        $stored = Setting::query()->where('key', $key)->value('key');

        return is_string($stored) ? $stored : $key;
    }

    /**
     * A generic saver's payload with every key spelled the way the row stores it (the collation is case-blind, every PHP
     * check on the key is not): a stored row keeps its own spelling; with no row, an other-case spelling of a key a feature
     * or the base owns is lower-cased. When two spellings land on one key the exact one wins. Run before the protected-key
     * strip and the activation checks, so both judge the key the write will really hit.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function canonicalKeys(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $key = (string) $key;
            $canonical = $key;

            if (self::isValidKey($key)) {
                $canonical = self::storedKey($key);

                if ($canonical === $key && strtolower($key) !== $key && self::isKnownBaseKey(strtolower($key))) {
                    $canonical = strtolower($key);
                }
            }

            if ($canonical !== $key && array_key_exists($canonical, $data)) {
                continue;
            }

            $out[$canonical] = $value;
        }

        return $out;
    }

    /**
     * The keys the generic savers judge by their exact text (a rate check, a period check, a dead-key unset, a prefix test), plus
     * the owned and guarded ones: an other-case spelling of one of these with no row must be read as the key itself, or
     * the check is skipped and the collation still folds the write onto the real name.
     */
    private const SAVER_JUDGED_KEYS = [
        'background_type', 'background_color', 'gradient_1', 'gradient_2', 'gradient_3', 'brand_background_type',
        'brand_background_image', 'brand_image', 'box_background_color', 'dark_mode', 'app_background_image',
    ];

    private static function isKnownBaseKey(string $lower): bool
    {
        return self::ownsKey($lower)
            || in_array($lower, self::SAVER_JUDGED_KEYS, true)
            || in_array($lower, array_merge([], ...array_values(self::$judged)), true)
            || in_array($lower, \App\Services\Settings\SensitiveKeyGuard::protectedKeys(), true)
            || str_starts_with($lower, 'brand_')
            || str_starts_with($lower, 'region_')
            || str_starts_with($lower, 'remove_');
    }

    /**
     * Whether any registered feature owns this key (see SettingsGuardRule::ownsKey). A key that is not a valid settings key
     * is nobody's to write, so it counts as owned: a generic writer strips it.
     */
    public static function ownsKey(string $key): bool
    {
        if (! self::isValidKey($key) || self::isBaseSecret($key)) {
            return true;
        }

        foreach (self::$rules as $rule) {
            if ($rule->ownsKey($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A generic settings writer's payload without the keys a feature owns. For writers that are NOT that feature's page:
     * they would otherwise let a role with another screen's permission write the feature's secrets and switches.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $stripped  the names removed (names only, never values)
     * @return array<string, mixed>
     */
    public static function withoutOwnedKeys(array $data, &$stripped = []): array
    {
        $stripped = [];

        foreach (array_keys($data) as $key) {
            if (self::ownsKey((string) $key)) {
                $stripped[] = (string) $key;
                unset($data[$key]);
            }
        }

        return $data;
    }

    public static function keepsStoredOnBlank(string $key, mixed $value): bool
    {
        if (self::isBaseSecret($key) && self::isBlankSecret($value)) {
            return true;
        }

        foreach (self::$rules as $rule) {
            if ($rule->keepsStoredOnBlank($key, $value)) {
                return true;
            }
        }

        return false;
    }

    public static function saving(Setting $setting): void
    {
        // an old row saved under its own unchanged key is not re-judged; a new row or a renamed one is
        if (! $setting->exists || $setting->isDirty('key')) {
            self::assertValidKey((string) $setting->key);
        }

        // a blank write on a stored base secret leaves the stored value as is (every writer: savers, seeders, tinker)
        if ($setting->exists && self::isBaseSecret((string) $setting->key) && $setting->isDirty('value') && self::isBlankSecret($setting->value)) {
            $setting->value = $setting->getOriginal('value');
        }

        foreach (self::$rules as $rule) {
            $rule->saving($setting);
        }
    }

    private static function isBaseSecret(string $key): bool
    {
        return self::isValidKey($key) && in_array(strtolower($key), self::secretKeys(), true);
    }

    private static function isBlankSecret(mixed $value): bool
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' || $value === self::SECRET_PLACEHOLDER;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$rules = [];
    }
}
