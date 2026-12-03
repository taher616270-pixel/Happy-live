<?php

namespace App\Services\Notifications;

use App\Models\AdminNotificationPref;
use App\Models\NotificationTemplate;

/**
 * The notification types of the PANEL: what each staff member may switch off on "My notification settings". The second
 * audience of the notifications; the app users' types are NotificationTypes, a registry of its own, and the two never share a key or a row.
 *
 * A type is a staff event of notification_templates (audience 'admin'): the base's five, planted from NotificationCatalog, and the ones a
 * feature declares in slots.notification_types with `audience: admin` (its `type`, or the event key when it gives none). The base names no
 * feature: a type exists exactly while its row does, so a feature that is removed takes its types with it. Every staff member sees every
 * type; the choice is theirs alone and only the OFF rows are stored.
 */
final class AdminNotificationTypes
{
    public const BASE_GROUP = 'base';

    /** the type key an admin event is delivered under: a feature's `type`, else the base's panel type, else the event key */
    public static function keyOf(array $definition): string
    {
        return (string) ($definition['type'] ?? $definition['panel_type'] ?? $definition['key']);
    }

    /**
     * @return array<string, array{key:string, label:string, group:string, default:bool}> the base's types first (the catalogue: they exist even when a
     *         row was deleted, Notifier falls back to it), then the ones the rows of the installed features declare
     */
    public static function all(): array
    {
        $out = [];
        foreach (NotificationCatalog::all() as $eventKey => $event) {
            if ($event['audience'] !== NotificationCatalog::ADMIN) {
                continue;
            }
            $key = self::keyOf(['key' => $eventKey, 'type' => $event['type'] ?? null, 'panel_type' => $event['panel_type'] ?? null]);
            $out[$key] ??= ['key' => $key, 'label' => self::labelOf($key), 'group' => self::BASE_GROUP, 'default' => (bool) $event['enabled']];
        }
        if (NotificationTemplates::ready()) {
            foreach (NotificationTemplate::query()->where('audience', NotificationCatalog::ADMIN)->whereNotNull('feature_slug')->orderBy('id')->get(['key', 'feature_slug', 'type_key', 'panel_type', 'enabled']) as $row) {
                $key = self::keyOf(['key' => $row->key, 'type' => $row->type_key, 'panel_type' => $row->panel_type]);
                $out[$key] ??= ['key' => $key, 'label' => self::labelOf($key), 'group' => $row->feature_slug, 'default' => (bool) $row->enabled];
            }
        }

        return $out;
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** @return list<string> the types this admin switched off, restricted to the types that exist */
    public static function lockedKeysOf(int $adminId): array
    {
        $keys = AdminNotificationPref::query()->where('admin_id', $adminId)->where('enabled', false)->pluck('type_key')->all();
        $all = self::all();

        return array_values(array_filter($keys, fn ($k) => isset($all[$k])));
    }

    /** @return list<int> the admins who switched $typeKey off */
    public static function lockedAdminIds(string $typeKey): array
    {
        return AdminNotificationPref::query()->where('type_key', $typeKey)->where('enabled', false)->pluck('admin_id')->map(fn ($id) => (int) $id)->all();
    }

    /** switch one type on or off for one admin; false when no such type exists (nothing is written) */
    public static function set(int $adminId, string $typeKey, bool $enabled): bool
    {
        if (! self::has($typeKey)) {
            return false;
        }
        if ($enabled) {
            AdminNotificationPref::query()->where('admin_id', $adminId)->where('type_key', $typeKey)->delete();
        } else {
            AdminNotificationPref::query()->upsert(
                [['admin_id' => $adminId, 'type_key' => $typeKey, 'enabled' => false, 'created_at' => now(), 'updated_at' => now()]],
                ['admin_id', 'type_key'],
                ['enabled', 'updated_at'],
            );
        }

        return true;
    }

    /** the label is a translation key, never the text */
    private static function labelOf(string $key): string
    {
        return 'notification_types.admin_' . str_replace('.', '_', $key);
    }
}
