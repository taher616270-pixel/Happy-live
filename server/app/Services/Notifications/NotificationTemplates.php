<?php

namespace App\Services\Notifications;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Models\NotificationTemplate;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\Translated;
use App\Support\I18n\TranslationRejected;
use App\Support\I18n\TranslationWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The table of notification templates: planting the base catalogue and a feature's own rows (slots.notification_types), taking a
 * feature's rows out when it goes, and reading one row's text in a language.
 *
 * Planting is INSERT-IF-MISSING by key: an install that edited a text keeps it, and a deleted base row simply comes back on the next plant.
 * Nothing in the base depends on a feature's rows: a send for a key with no row falls back to NotificationCatalog.
 */
final class NotificationTemplates
{
    private const KEY = '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)*$/D';

    /** push is still accepted in a manifest (an older feature): for a user event it is folded into in_app, for a staff event it is the browser push */
    private const CHANNELS = ['push', 'in_app', 'email', 'panel', 'dialog'];

    /** every translatable text of a row => the in-app field whose text a language starts with (the email's texts start as the in-app ones) */
    public const TEXT_FIELDS = ['title' => 'title', 'body' => 'body', 'email_subject' => 'title', 'email_header' => 'title', 'email_body' => 'body'];

    /** the two channels a USER sees and switches; dialog and panel are internal */
    public const USER_CHANNELS = ['in_app', 'email'];

    /**
     * The channels a row is stored with. A user event: push is folded into in_app (push is how in_app reaches the phone, not a channel),
     * and (when planting, $addEmail) email is added unless the event is a dialog; reading a row never adds it back, or the admin could not switch it off. A staff event is kept as declared.
     *
     * @param list<string> $channels
     * @return list<string>
     */
    public static function normalizeChannels(array $channels, string $audience, bool $addEmail = false): array
    {
        if ($audience !== NotificationCatalog::USER) {
            return array_values(array_unique($channels));
        }
        $out = [];
        foreach ($channels as $channel) {
            $channel = $channel === 'push' ? 'in_app' : $channel;
            if (! in_array($channel, $out, true)) {
                $out[] = $channel;
            }
        }
        if ($addEmail && ! in_array('dialog', $out, true) && ! in_array('email', $out, true)) {
            $out[] = 'email';
        }

        return $out;
    }

    public static function ready(): bool
    {
        return Schema::hasTable('notification_templates');
    }

    /** @return int rows planted */
    public static function plantBase(): int
    {
        return self::plant(NotificationCatalog::all(), null);
    }

    /**
     * @param array<string, array<string,mixed>> $definitions key => NotificationCatalog row shape
     * @return int rows planted (rows already there are left as they are)
     */
    public static function plant(array $definitions, ?string $featureSlug): int
    {
        if (! self::ready()) {
            return 0;
        }

        $planted = 0;
        $sort = 0;
        foreach ($definitions as $key => $def) {
            $sort++;
            [$default, $others] = self::splitTexts($def['texts']);
            $existing = NotificationTemplate::query()->where('key', $key)->first();
            if ($existing !== null) {
                // the row stays as the admin left it; a language that has no text yet (the languages were seeded after the row) is filled
                self::plantTranslations($existing, $others);

                continue;
            }

            $row = NotificationTemplate::query()->create([
                'key' => $key,
                'audience' => $def['audience'],
                'feature_slug' => $featureSlug,
                'channels' => implode(',', self::normalizeChannels($def['channels'], $def['audience'], true)),
                'title' => $default['title'],
                'body' => $default['body'],
                // the email starts as the in-app text: subject and header = the title, the message = the body
                'email_subject' => $default['title'],
                'email_header' => $default['title'],
                'email_body' => $default['body'],
                'variables' => implode(',', $def['variables']),
                'type_key' => $def['type'] ?? null,
                'message_type' => $def['message_type'] ?? null,
                'panel_type' => $def['panel_type'] ?? null,
                'enabled' => (bool) $def['enabled'],
                'mandatory' => (bool) $def['mandatory'],
                'email_default' => (bool) ($def['email_default'] ?? false),
                'editable' => (bool) $def['editable'],
                'sort' => $sort,
            ]);
            self::plantTranslations($row, $others);
            $planted++;
        }

        return $planted;
    }

    /** a feature goes: its rows and the keys of their texts go with it, in one transaction */
    public static function removeFeature(string $slug): int
    {
        if (! self::ready()) {
            return 0;
        }

        return DB::transaction(function () use ($slug): int {
            $ids = NotificationTemplate::query()->where('feature_slug', $slug)->pluck('id')->all();
            foreach (NotificationTemplate::query()->whereIn('id', $ids)->get() as $row) {
                $row->delete();
            }
            if ($ids !== [] && Schema::hasTable('translation_keys')) {
                $keyIds = DB::table('translation_keys')->where('ref_table', 'notification_templates')->whereIn('ref_id', $ids)->pluck('id')->all();
                if ($keyIds !== []) {
                    DB::table('translation_values')->whereIn('key_id', $keyIds)->delete();
                    DB::table('translation_keys')->whereIn('id', $keyIds)->delete();
                }
            }

            return count($ids);
        });
    }

    /**
     * What a manifest's slots.notification_types would plant, or the reasons it is refused. Read by the installer's plan, so a bad
     * declaration stops the install before anything is written.
     *
     * @param mixed $slot slots.notification_types of the feature.json
     * @return array{0: array<string, array<string,mixed>>, 1: list<string>} definitions by full key, problems
     */
    public static function parseSlot(mixed $slot, string $slug): array
    {
        $out = [];
        $problems = [];
        if (! is_array($slot) || ($slot !== [] && ! array_is_list($slot))) {
            return [[], ['slots.notification_types must be a list of events']];
        }
        foreach ($slot as $i => $e) {
            $p = "slots.notification_types.{$i}";
            if (! is_array($e)) {
                $problems[] = "{$p}: an event is an object";

                continue;
            }
            $key = $e['key'] ?? null;
            if (! is_string($key) || preg_match(self::KEY, $key) !== 1 || ! str_starts_with($key, $slug . '.') || strlen($key) > 64) {
                $problems[] = "{$p}.key must be '{$slug}.<event>' (lowercase, digits, _ and .)";

                continue;
            }
            if (isset($out[$key])) {
                $problems[] = "{$p}.key '{$key}' is declared twice";

                continue;
            }
            $before = count($problems);
            $audience = $e['audience'] ?? null;
            if (! in_array($audience, [NotificationCatalog::USER, NotificationCatalog::ADMIN], true)) {
                $problems[] = "{$p}.audience must be user or admin";
            }
            $channels = $e['channels'] ?? null;
            if (! is_array($channels) || $channels === [] || array_diff($channels, self::CHANNELS) !== []) {
                $problems[] = "{$p}.channels must be a non-empty list of " . implode(', ', self::CHANNELS);
            }
            $vars = $e['variables'] ?? [];
            if (! is_array($vars) || array_filter($vars, fn ($v) => ! is_string($v) || preg_match('/^[a-z][a-z0-9_]*$/D', $v) !== 1)) {
                $problems[] = "{$p}.variables must be a list of lowercase names";
                $vars = [];
            }
            $texts = [];
            foreach (['en', 'ar'] as $lang) {
                $t = $e['texts'][$lang] ?? null;
                if (is_array($t) && is_string($t['title'] ?? null) && is_string($t['body'] ?? null) && trim($t['title']) !== '' && trim($t['body']) !== '') {
                    $texts[$lang] = ['title' => $t['title'], 'body' => $t['body']];
                }
            }
            if (! isset($texts['en'])) {
                $problems[] = "{$p}.texts.en {title, body} is required (English is the last fallback)";
            }
            foreach ($texts as $lang => $t) {
                $unknown = self::unknownVariables($t['title'] . ' ' . $t['body'], $vars);
                if ($unknown !== []) {
                    $problems[] = "{$p}.texts.{$lang} uses {" . implode('}, {', $unknown) . '} which is not in variables';
                }
            }
            $type = $e['type'] ?? null;
            if ($type !== null && (! is_string($type) || preg_match('/^[a-z][a-z0-9_.]{1,63}$/D', $type) !== 1)) {
                $problems[] = "{$p}.type must be a NotificationTypes key";
            }
            if (count($problems) === $before) {
                $out[$key] = [
                    'audience' => $audience, 'channels' => $channels, 'variables' => $vars, 'enabled' => (bool) ($e['default'] ?? true),
                    'mandatory' => (bool) ($e['mandatory'] ?? false), 'email_default' => (bool) ($e['default_email'] ?? false), 'editable' => (bool) ($e['editable'] ?? ($audience === 'user')),
                    // a staff event is switched on and off by its own type key (My notification settings): the `type` it gives, else its event key
                    'type' => $audience === NotificationCatalog::ADMIN ? ($type ?? $key) : $type, 'message_type' => is_string($e['message_type'] ?? null) ? $e['message_type'] : null,
                    'panel_type' => null, 'texts' => $texts,
                ];
            }
        }

        return [$out, $problems];
    }

    /** the row of a key, or null (a key the table does not have yet: the caller falls back to the catalogue) */
    public static function find(string $key): ?NotificationTemplate
    {
        if (! self::ready()) {
            return null;
        }

        return NotificationTemplate::query()->where('key', $key)->first();
    }

    /** @return array{title:string, body:string} the row's text for a language (the translation system's chain, then the default-language column) */
    public static function textOf(NotificationTemplate $row, string $language): array
    {
        return ['title' => Translated::of($row, 'title', $language), 'body' => Translated::of($row, 'body', $language)];
    }

    /**
     * The email's three texts in a language. An email field nobody wrote (or that still says what the in-app text says) follows the in-app text, so
     * a language that has a translation of the title has an email subject in it too; one the admin changed is that text (translated by the system).
     *
     * @return array{subject:string, header:string, body:string}
     */
    public static function emailTextOf(NotificationTemplate $row, string $language): array
    {
        $read = function (string $email, string $inApp) use ($row, $language): string {
            $own = trim(Translated::of($row, $email, $language));
            $followsInApp = trim((string) $row->getAttribute($email)) === trim((string) $row->getAttribute($inApp)) && $own === trim((string) $row->getAttribute($email));

            return $followsInApp ? Translated::of($row, $inApp, $language) : $own;
        };

        return ['subject' => $read('email_subject', 'title'), 'header' => $read('email_header', 'title'), 'body' => $read('email_body', 'body')];
    }

    /**
     * Values for the preview of a text: the app's name, a sample for each other variable (notification_sample.<name>), else the {name} as written.
     *
     * @param list<string> $variables
     * @return array<string,string>
     */
    public static function sampleValues(array $variables, ?string $language = null): array
    {
        $language ??= app()->getLocale();
        $out = [];
        foreach ($variables as $name) {
            $key = 'notification_sample.' . $name;
            $text = __($key, [], $language);
            $out[$name] = $name === 'app' ? \App\Helpers\CustomNotification::appNameOrBrand($language) : ($text !== $key ? $text : '{' . $name . '}');
        }

        return $out;
    }

    /** replace {name} with its value; a name the template does not list stays as written (saving refuses such a text) */
    public static function fill(string $text, array $allowed, array $values): string
    {
        $map = [];
        foreach ($allowed as $name) {
            $map['{' . $name . '}'] = (string) ($values[$name] ?? '');
        }

        return strtr($text, $map);
    }

    /** @return list<string> the variables a text uses that its row does not list, for the edit screen's validation */
    public static function unknownVariables(string $text, array $allowed): array
    {
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_.]*)\}/', $text, $m);

        return array_values(array_diff(array_unique($m[1]), $allowed));
    }

    /** @return array{0: array{title:string, body:string}, 1: array<string, array{title:string, body:string}>} the default-language text, the other languages */
    private static function splitTexts(array $texts): array
    {
        $default = Schema::hasTable('languages') ? Language::defaultCode() : 'en';
        $chosenLanguage = isset($texts[$default]) ? $default : 'en';
        $chosen = $texts[$chosenLanguage];
        unset($texts[$chosenLanguage]);

        return [$chosen, $texts];
    }

    private static function plantTranslations(NotificationTemplate $row, array $others): void
    {
        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('languages')) {
            return;
        }
        foreach ($others as $language => $text) {
            if (! Language::query()->where('code', $language)->exists()) {
                continue;
            }
            foreach (self::TEXT_FIELDS as $field => $from) {
                $key = TranslationKey::query()
                    ->where('kind', TranslationKey::KIND_CONTENT)->where('key_hash', ContentKeys::hash($row->getTable(), $row->getKey(), $field))->first();
                if ($key === null) {
                    continue;
                }
                try {
                    TranslationWriter::save($key, $language, $text[$from], TranslationValue::ORIGIN_FILE, publish: false, keepExisting: true);
                } catch (TranslationRejected) {
                    // a text the guard refuses stays unplanted: the reader falls back to the default language
                }
            }
        }
    }
}
