<?php

namespace App\Services\Notifications;

use App\Models\NotificationTemplate;
use App\Models\UserNotificationPref;
use App\Services\AppFeatureService;

/**
 * NT-1: the registry of notification types a user can switch on and off.
 *
 * Every feature registers its own types (from its service provider, or later from the `notification_types` slot of its
 * feature.json - both end up here). A key is registered once: a second registration of the same key is a mistake and
 * throws, so two features can never silently share a toggle. Keys are stable once shipped (users' choices are stored by
 * key); the label is a translation key, never the text.
 *
 * The base lists only the type it sends: `system` (security, account and payment messages); the user may switch it off. Any other type is the
 * feature's: it exists only while that feature is installed, and goes with it. A feature that declares an event with a `type` in slots.notification_types gets that type here too (read from
 * its notification_templates row, so removing the feature takes the type with it); a type a service provider registers itself wins.
 */
final class NotificationTypes
{
    public const SYSTEM = 'system';

    public const BASE_GROUP = 'base';

    public const IN_APP = 'in_app';

    public const EMAIL = 'email';

    private const KEY_PATTERN = '/^[a-z][a-z0-9_.]{1,63}$/';

    /** @var array<string, array{key:string, label:string, group:string, default:bool}> */
    private static array $types = [];

    /** @var array<string,true> keys that came from a template row, not from a provider: a provider registering the same key replaces them */
    private static array $fromTemplates = [];

    private static bool $templatesLoaded = false;

    public static function register(string $key, string $labelKey, string $group, bool $default = true, bool $defaultEmail = false): void
    {
        self::bootBase();
        if (isset(self::$fromTemplates[$key])) {
            unset(self::$types[$key], self::$fromTemplates[$key]);
        }
        self::add($key, $labelKey, $group, $default, $defaultEmail);
    }

    public static function has(string $key): bool
    {
        self::boot();

        return isset(self::$types[$key]);
    }

    /** @return array{key:string, label:string, group:string, default:bool}|null */
    public static function get(string $key): ?array
    {
        self::boot();

        return self::$types[$key] ?? null;
    }

    /** @return array<string, array{key:string, label:string, group:string, default:bool}> */
    public static function all(): array
    {
        self::boot();

        return self::$types;
    }

    /**
     * What the settings screen shows: every registered type whose feature is on (switching a feature off hides its
     * types; the stored choices stay). Grouped by feature slug.
     *
     * @return array<string, list<array{key:string, label:string, description:string, default:bool, default_email:bool}>> label and description are translation keys
     */
    public static function switchableByGroup(): array
    {
        $out = [];
        $on = [];
        foreach (self::all() as $type) {
            // once per group: the answer reads the module list from disk
            if (! ($on[$type['group']] ??= self::groupIsOn($type['group']))) {
                continue;
            }
            $out[$type['group']][] = ['key' => $type['key'], 'label' => $type['label'], 'description' => $type['label'] . '.description', 'default' => $type['default'], 'default_email' => $type['default_email']];
        }

        return $out;
    }

    /** @return list<string> the keys this user switched off on a channel, restricted to types that are registered */
    public static function lockedKeysOf(int $userId, string $channel = self::IN_APP): array
    {
        self::boot();
        $keys = UserNotificationPref::query()->where('user_id', $userId)->where('channel', $channel)->where('enabled', false)->pluck('type_key')->all();

        return array_values(array_filter($keys, fn ($k) => isset(self::$types[$k])));
    }

    /** @param list<int> $userIds @return list<int> those of $userIds who switched $typeKey off on a channel */
    public static function lockedUserIds(array $userIds, string $typeKey, string $channel = self::IN_APP): array
    {
        if ($userIds === []) {
            return [];
        }

        return UserNotificationPref::query()
            ->where('type_key', $typeKey)->where('channel', $channel)->where('enabled', false)->whereIn('user_id', $userIds)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * A mandatory type cannot be switched off in_app (email always can): `system`, and any type whose every event is mandatory.
     * An in_app lock row of such a type is ignored when sending, whatever wrote it.
     */
    public static function isMandatory(string $typeKey, ?array $map = null): bool
    {
        return ($map ?? self::mandatoryMap())[$typeKey] ?? ($typeKey === self::SYSTEM);
    }

    /** @return array<string,bool> type => mandatory, in ONE query: `system`, and any type whose every user event is mandatory */
    public static function mandatoryMap(): array
    {
        $map = [self::SYSTEM => true];
        if (! NotificationTemplates::ready()) {
            return $map;
        }
        $rows = NotificationTemplate::query()->where('audience', NotificationCatalog::USER)->whereNotNull('type_key')->get(['type_key', 'mandatory']);
        foreach ($rows->groupBy('type_key') as $key => $group) {
            $map[$key] = $key === self::SYSTEM || $group->every(fn ($r) => (bool) $r->mandatory);
        }

        return $map;
    }

    /** whether the type exists and a channel of it may be written: in_app of a mandatory type may not */
    public static function canSwitch(string $typeKey, string $channel): bool
    {
        return self::has($typeKey) && in_array($channel, NotificationTemplates::USER_CHANNELS, true)
            && ! ($channel === self::IN_APP && self::isMandatory($typeKey));
    }

    /** whether a channel of a type is on for a user who never chose: in_app always, email as the type's registration says (system only, by default) */
    public static function defaultFor(string $typeKey, string $channel): bool
    {
        self::boot();

        return $channel === self::EMAIL ? (bool) (self::$types[$typeKey]['default_email'] ?? false) : true;
    }

    /** @param list<int> $userIds @return list<int> those of $userIds a channel of the type may reach: their own choice, else the default (read from the registration; no row is written for it) */
    public static function allowedUserIds(array $userIds, string $typeKey, string $channel): array
    {
        if ($userIds === []) {
            return [];
        }
        $default = self::defaultFor($typeKey, $channel);
        $chosen = UserNotificationPref::query()->where('type_key', $typeKey)->where('channel', $channel)->whereIn('user_id', $userIds)
            ->pluck('enabled', 'user_id')->map(fn ($v) => (bool) $v)->all();

        return array_values(array_filter($userIds, fn ($id) => $chosen[$id] ?? $default));
    }

    /** @return array<string, array{mandatory:bool, in_app:bool, email:bool}> type => what this user has now, the default where they never chose */
    public static function stateOf(int $userId): array
    {
        self::boot();
        $rows = UserNotificationPref::query()->where('user_id', $userId)->get(['type_key', 'channel', 'enabled']);
        $chosen = [];
        foreach ($rows as $r) {
            $chosen[$r->type_key][$r->channel] = (bool) $r->enabled;
        }
        $out = [];
        $mandatory = self::mandatoryMap();
        foreach (self::$types as $key => $type) {
            $out[$key] = [
                'mandatory' => self::isMandatory($key, $mandatory),
                self::IN_APP => self::isMandatory($key, $mandatory) || ($chosen[$key][self::IN_APP] ?? self::defaultFor($key, self::IN_APP)),
                self::EMAIL => $chosen[$key][self::EMAIL] ?? self::defaultFor($key, self::EMAIL),
            ];
        }

        return $out;
    }

    /** set one channel of one type for one user. A choice equal to the default is the absence of a row; false when it may not be switched (nothing is written) */
    public static function set(int $userId, string $typeKey, string $channel, bool $enabled): bool
    {
        if (! self::canSwitch($typeKey, $channel)) {
            return false;
        }
        if ($enabled === self::defaultFor($typeKey, $channel)) {
            UserNotificationPref::query()->where('user_id', $userId)->where('type_key', $typeKey)->where('channel', $channel)->delete();
        } else {
            UserNotificationPref::query()->upsert(
                [['user_id' => $userId, 'type_key' => $typeKey, 'channel' => $channel, 'enabled' => $enabled, 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'type_key', 'channel'],
                ['enabled', 'updated_at'],
            );
        }

        return true;
    }

    /**
     * Keep out of an in-app notifications query (official_messages) the rows of a type this user switched off in_app. A row with no
     * type always stays, and so does a row of a mandatory type. One place, so the list and the unread badge cannot disagree.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    public static function hideLockedFrom($query, int $userId)
    {
        $map = self::mandatoryMap();
        $locked = array_values(array_filter(self::lockedKeysOf($userId, self::IN_APP), fn ($k) => ! self::isMandatory($k, $map)));

        return $locked === [] ? $query : $query->where(fn ($w) => $w->whereNull('notification_type')->orWhereNotIn('notification_type', $locked));
    }

    /** Test helper: forget everything registered (the base type comes back on the next read). */
    public static function flush(): void
    {
        self::$types = [];
        self::$fromTemplates = [];
        self::$templatesLoaded = false;
    }

    private static function boot(): void
    {
        self::bootBase();
        self::loadTemplateTypes();
    }

    private static function bootBase(): void
    {
        if (! isset(self::$types[self::SYSTEM])) {
            self::add(self::SYSTEM, 'notification_types.system', self::BASE_GROUP, true, true);
        }
    }

    /** the switchable types the features' USER rows declare (an admin event's type is the staff's, never the user's screen); read once, when a reader first asks (a provider registers during boot, before that) */
    private static function loadTemplateTypes(): void
    {
        // while the providers boot the database may be older than the code (php artisan migrate boots the application before it adds the column
        // this query reads): a type is asked for then only to see whether a provider registered it, and register() replaces a template's type anyway
        $app = \Illuminate\Container\Container::getInstance();
        if (self::$templatesLoaded || ($app instanceof \Illuminate\Foundation\Application && ! $app->isBooted()) || ! NotificationTemplates::ready()) {
            return;
        }
        self::$templatesLoaded = true;
        $byType = [];
        foreach (NotificationTemplate::query()->where('audience', NotificationCatalog::USER)->whereNotNull('feature_slug')->whereNotNull('type_key')->orderBy('id')->get(['key', 'feature_slug', 'type_key', 'enabled', 'email_default']) as $row) {
            $byType[$row->type_key][] = $row;
        }
        foreach ($byType as $typeKey => $rows) {
            if (isset(self::$types[$typeKey])) {
                continue;
            }
            $row = self::ownerRow((string) $typeKey, $rows);
            self::add((string) $typeKey, 'notification_types.' . str_replace('.', '_', (string) $typeKey), $row->feature_slug, (bool) $row->enabled, (bool) $row->email_default);
            self::$fromTemplates[$typeKey] = true;
        }
    }

    /**
     * Several features may declare an event on one type (a gateway's held order delivered is a wallet recharge). The type belongs to the feature
     * its key is named after (`wallet_recharge` -> `wallet`, the longest such slug), never to whichever row was installed first; a type named
     * after none of them goes to the first slug alphabetically, so the group never depends on the order of the rows.
     *
     * @param  list<object>  $rows
     */
    private static function ownerRow(string $typeKey, array $rows): object
    {
        $named = fn ($r) => $typeKey === $r->feature_slug || str_starts_with($typeKey, $r->feature_slug . '_') ? strlen($r->feature_slug) : -1;
        usort($rows, fn ($a, $b) => [$named($b), $a->feature_slug, $a->key] <=> [$named($a), $b->feature_slug, $b->key]);

        return $rows[0];
    }

    private static function add(string $key, string $labelKey, string $group, bool $default, bool $defaultEmail = false): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException("Notification type key '{$key}' is not valid.");
        }
        if (isset(self::$types[$key])) {
            throw new \LogicException("Notification type '{$key}' is already registered by group '" . self::$types[$key]['group'] . "'.");
        }

        self::$types[$key] = ['key' => $key, 'label' => $labelKey, 'group' => $group, 'default' => $default, 'default_email' => $defaultEmail];
    }

    private static function groupIsOn(string $group): bool
    {
        return $group === self::BASE_GROUP || (\App\Support\FeatureSwitchModules::featureInstalled($group) && AppFeatureService::isEnable($group));
    }
}
