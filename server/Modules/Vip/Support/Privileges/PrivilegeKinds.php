<?php

declare(strict_types=1);

namespace Modules\Vip\Support\Privileges;

use App\Admin\Support\PanelSlots;
use App\Support\UserPayload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\VipPrivilege;

/**
 * The privilege KINDS a VIP level can carry. VIP owns none but its icon: every feature that is installed registers its own in the
 * panel slot `vip.privileges` from its provider's boot() (key = the kind number), and a feature that is off or removed registers nothing,
 * so the list, the level form, the app answers and the gate see exactly the installed features' kinds. Nothing registered = an empty list.
 *
 *   PanelSlots::register('vip.privileges', '18', '<owner slug>', [
 *       'mode' => 'item',                  // 'item': the admin gives each level its own store product of this kind (frame, entrance, bubble...)
 *                                          // 'switch': on or off for the level, no product (protection, hide last seen...)
 *       'name' => 'mall::vip.colored_name', // shown to the admin: a translation key (or a plain text). The row keeps ONE name in the panel's
 *                                          // default language; the same key in the other installed languages becomes its translations
 *       'title' => '...',                  // optional, the longer line (same rule)
 *       'description' => '...',            // optional, the text of the privilege's page
 *       'img1' => 'files/x.png', 'img2' => 'files/y.png',             // optional pictures
 *       'payload' => 'hide_visits',        // optional: the user-payload key that answers "does he hold it" (bool)
 *       'card_flag' => 'visit_hidden',     // optional: the flag name the app reads off the user cards
 *       'user_switch' => false,            // true (switch kinds): the user's own on/off button really governs it (PrivilegeGate::has)
 *       'default' => false,                // true: every level has it, the form does not offer it (only the VIP icon)
 *   ]);
 *
 * The level links to a kind through vip_prev -> vip_privileges.id; a vip_privileges row is made the first time a registered kind is
 * listed (sync()) and is never read for a kind nobody registers.
 */
final class PrivilegeKinds
{
    public const PLACE = 'vip.privileges';

    public const MODE_ITEM = 'item';

    public const MODE_SWITCH = 'switch';

    /** the one kind VIP owns: the VIP icon (store item type 10), on every level without being picked */
    public const ICON = 10;

    public static function register(int $kind, string $owner, array $data): void
    {
        $mode = $data['mode'] ?? self::MODE_ITEM;
        if (! in_array($mode, [self::MODE_ITEM, self::MODE_SWITCH], true)) {
            throw new \InvalidArgumentException("privilege kind {$kind} ('{$owner}'): mode must be item or switch");
        }
        PanelSlots::register(self::PLACE, (string) $kind, $owner, ['mode' => $mode] + $data);
    }

    /** @return array<int,array<string,mixed>> kind => data, by kind number */
    public static function all(): array
    {
        $out = [];
        foreach (PanelSlots::all(self::PLACE) as $kind => $data) {
            $out[(int) $kind] = $data;
        }
        ksort($out);

        return $out;
    }

    /** @return list<int> */
    public static function types(): array
    {
        return array_keys(self::all());
    }

    public static function has(int $kind): bool
    {
        return PanelSlots::get(self::PLACE, (string) $kind) !== null;
    }

    public static function get(int $kind): ?array
    {
        return PanelSlots::get(self::PLACE, (string) $kind);
    }

    /** a switch kind: a flag on the level, no product */
    public static function isSwitch(int|string|null $kind): bool
    {
        return is_numeric($kind) && (self::get((int) $kind)['mode'] ?? null) === self::MODE_SWITCH;
    }

    /** the kinds the form offers (the default one comes with every level) */
    public static function selectable(): array
    {
        return array_keys(array_filter(self::all(), fn (array $d) => ! ($d['default'] ?? false)));
    }

    /** does this level carry the registered kind that names this card flag (false when nobody registered one) */
    public static function levelCarries(\Modules\Vip\Entities\OVip $vip, string $flag): bool
    {
        $kind = self::kindOfCardFlag($flag);

        return $kind !== null && $vip->privilegs->contains(fn ($p) => (int) $p->type === $kind);
    }

    /** @return list<int> the kinds the user's own button governs (registered with `user_switch` => true): a behaviour or a thing he wears */
    public static function enforced(): array
    {
        return array_keys(array_filter(self::all(), fn (array $d) => (bool) ($d['user_switch'] ?? false)));
    }

    /** @return list<int> the kinds every level has without being picked (`default` => true): an active VIP of any level holds them */
    public static function defaults(): array
    {
        return array_keys(array_filter(self::all(), fn (array $d) => (bool) ($d['default'] ?? false)));
    }

    /** @return list<string> the card flags the installed features registered (`card_flag`): what the user answers carry, nothing else */
    public static function cardFlags(): array
    {
        $out = [];
        foreach (self::all() as $data) {
            if (isset($data['card_flag'])) {
                $out[] = (string) $data['card_flag'];
            }
        }

        return array_values(array_unique($out));
    }

    public static function kindOfCardFlag(string $flag): ?int
    {
        foreach (self::all() as $kind => $data) {
            if (($data['card_flag'] ?? null) === $flag) {
                return $kind;
            }
        }

        return null;
    }

    /** the vip_privileges rows of the registered kinds (made when missing); a kind nobody registers is never in it */
    public static function query(): Builder
    {
        self::sync();

        return VipPrivilege::query()->whereIn('type', self::types());
    }

    public static function sync(): void
    {
        $have = DB::table('vip_privileges')->pluck('type')->map(fn ($t) => (int) $t)->all();
        $default = \App\Support\I18n\DefaultLanguageText::code();
        foreach (self::all() as $kind => $d) {
            // the row holds ONE name and ONE title, in the panel's default language; the registration gives a translation key (or a plain text),
            // and the same key in the other installed languages becomes the translations of the row
            [$name, $nameOthers] = self::registeredText($d['name'] ?? null, $default, (string) $kind, $d['name_en'] ?? null); // LEGACY-REGISTRATION-KEY: name_en is read until Chat, Mall and Profile register keys
            // the form requires a title: a kind registered by name only gets its name as the title
            [$title, $titleOthers] = self::registeredText($d['title'] ?? null, $default, '', $d['title_en'] ?? null); // LEGACY-REGISTRATION-KEY
            if ($title === '') {
                [$title, $titleOthers] = [$name, $nameOthers];
            }
            if (in_array($kind, $have, true)) {
                // a row made before this (title NULL or empty) cannot be saved from the form: fill only the blanks, never an admin's text
                DB::table('vip_privileges')->where('type', $kind)->where(fn ($q) => $q->whereNull('title')->orWhere('title', ''))
                    ->update(['title' => $title]);

                continue;
            }
            $id = DB::table('vip_privileges')->insertGetId([
                'type' => $kind, 'name' => $name, 'title' => $title,
                'img1' => $d['img1'] ?? null, 'img2' => $d['img2'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            self::keepOtherLanguages($id, 'name', $name, $nameOthers);
            self::keepOtherLanguages($id, 'title', $title, $titleOthers);
        }
    }

    /** the text of a kind's page in the reader's language: its registered `description` is a translation key (or a plain text) */
    public static function describe(int $kind): ?string
    {
        $value = trim((string) (self::get($kind)['description'] ?? ''));

        return $value === '' ? null : (string) __($value);
    }

    /** the name of a registered kind in the panel's default language (its registration is a translation key or a plain text) */
    public static function nameOf(int $kind): string
    {
        return self::registeredText(self::get($kind)['name'] ?? null, \App\Support\I18n\DefaultLanguageText::code(), (string) $kind, self::get($kind)['name_en'] ?? null)[0]; // LEGACY-REGISTRATION-KEY
    }

    /**
     * @return array{0:string,1:array<string,string>} the text in the default language, and the text in each other language that differs
     *                                                (a registration is a translation key such as `mall::vip.frame`; a text that is not a key is used as it is;
     *                                                an old registration is the Arabic text in `name` plus its English text in $legacyEnglish, both kept)
     */
    private static function registeredText(mixed $value, string $default, string $fallback, mixed $legacyEnglish = null): array
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return [$fallback, []];
        }
        $main = trim((string) __($value, [], $default));
        if ($main === '' || $main === $value && ! str_contains($value, '::')) {
            $english = trim((string) ($legacyEnglish ?? ''));
            if ($english === '' || $english === $value) {
                return [$value, []];
            }
            // the old registration: `name` is Arabic, the English text is its other half. The default language takes its own half (Arabic -> ar, any other -> English)
            $texts = ['ar' => $value, 'en' => $english];
            $mainCode = $default === 'ar' ? 'ar' : 'en';
            $others = [];
            foreach ($texts as $code => $text) {
                if ($code !== $mainCode && $code !== $default) {
                    $others[$code] = $text;
                }
            }

            return [$texts[$mainCode], $others];
        }
        $others = [];
        foreach (DB::table('languages')->whereNull('deleted_at')->where('code', '!=', $default)->pluck('code') as $code) {
            $text = trim((string) __($value, [], (string) $code));
            if ($text !== '' && $text !== $value && $text !== $main) {
                $others[(string) $code] = $text;
            }
        }

        return [$main, $others];
    }

    /** the key the other languages are translated against, plus the registration's text in each of them */
    private static function keepOtherLanguages(int $id, string $field, string $text, array $others): void
    {
        if ($text === '') {
            return;
        }
        $key = \App\Support\I18n\ContentKeys::ensure('vip_privileges', $id, $field, $text);
        foreach ($others as $code => $other) {
            if (! DB::table('languages')->where('code', $code)->whereNull('deleted_at')->exists()) {
                continue;
            }
            DB::table('translation_values')->insertOrIgnore([[
                'key_id' => $key->id, 'language_code' => $code, 'text' => \App\Support\I18n\TranslationText::normalize($other),
                'origin' => \App\Models\I18n\TranslationValue::ORIGIN_MANUAL, 'reviewed' => 1, 'quarantined' => 0,
                'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
            ]]);
        }
    }

    /** the answers "does he hold it" of the registered kinds that name a payload key (called once the providers have booted) */
    public static function bindPayloads(): void
    {
        foreach (self::all() as $kind => $d) {
            if (isset($d['payload'])) {
                UserPayload::register((string) $d['payload'], 'vip', fn ($user): bool => app(PrivilegeReader::class)->has($user, $kind));
            }
        }
    }
}
