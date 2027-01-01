<?php

namespace Modules\Vip\Admin\Support;

use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Illuminate\Http\Request;

/**
 * Which fields a product form shows for a ware type (voice-room/meow-live-backend#737, owner 2026-10-09): a product form offers
 * what its type reads and nothing else. The inventory behind the table is on the issue: every column here is one the API or
 * the app really reads for that type.
 *
 * The form is built from this (WareController, WareVipController) and the same table decides which posted fields are dropped
 * on save, so a request made without the page cannot write a column the type has no use for.
 */
final class VipWareFormFields
{
    public const PICTURE = 'picture';
    public const ANIMATION = 'animation';
    public const HALF = 'half';
    public const KEY = 'key';
    public const KEY_JSON = 'key_json';

    /** @var array<string, string[]> group => the posted fields it owns */
    private const COLUMNS = [
        self::PICTURE => ['show_img'],
        self::ANIMATION => ['img2', 'image_type1', 'image_type'],
        self::HALF => ['half_image_profile'],
        self::KEY => ['key'],
        self::KEY_JSON => ['key_json'],
    ];

    /** @var array<int, string[]> the kinds the store sells, and what each one reads */
    private const BY_TYPE = [
        4 => [self::PICTURE, self::ANIMATION],
        5 => [self::PICTURE, self::ANIMATION],
        6 => [self::PICTURE, self::ANIMATION],
        12 => [self::PICTURE, self::ANIMATION, self::KEY, self::KEY_JSON],
        7 => [self::PICTURE, self::ANIMATION, self::KEY],
        28 => [self::PICTURE, self::ANIMATION, self::HALF],
        40 => [self::PICTURE, self::ANIMATION],
    ];

    /** a REGISTERED item kind this table does not list keeps the fields the form always had for it */
    private const LEGACY = [self::PICTURE, self::ANIMATION, self::HALF, self::KEY, self::KEY_JSON];

    /**
     * @return string[] the groups of fields the type shows; none for no type yet (a new product that has not picked one)
     *                  and none for a behaviour (a flag on a VIP level, no picture, #735)
     */
    public static function groups(int|string|null $type): array
    {
        if (! is_numeric($type) || (int) $type <= 0) {
            return [];
        }

        $type = (int) $type;
        // a kind no installed feature registered writes no wearable field (owner 11-05: VIP has only what the features register)
        if (! PrivilegeKinds::has($type)) {
            return [];
        }

        if (isset(self::BY_TYPE[$type])) {
            return self::BY_TYPE[$type];
        }

        if (PrivilegeKinds::isSwitch($type)) {
            return [];
        }

        return self::LEGACY;
    }

    public static function has(int|string|null $type, string $group): bool
    {
        return in_array($group, self::groups($type), true);
    }

    /** @return string[] every posted field that is not the type's to write */
    public static function foreign(int|string|null $type): array
    {
        $own = self::groups($type);
        $out = [];
        foreach (self::COLUMNS as $group => $columns) {
            if (! in_array($group, $own, true)) {
                array_push($out, ...$columns);
            }
        }

        return $out;
    }

    /**
     * The type the form is built for: the one asked for in the address (a type picked on a new product, or changed on an old
     * one) or, on a save, the one posted; else the stored one. A type nobody can pick is ignored.
     */
    public static function formType(Request $request, int|string|null $stored, array $pickable): ?int
    {
        // a save carries the kind the admin chose in its body; a page asks for it in the address
        $asked = $request->isMethod('GET') ? $request->query('type') : $request->input('type');
        if (is_numeric($asked) && array_key_exists((int) $asked, $pickable)) {
            return (int) $asked;
        }

        return is_numeric($stored) ? (int) $stored : null;
    }

    /** Removes the posted fields the (final) type does not own, files included, before the form reads the request. */
    public static function scrub(Request $request, int|string|null $type): void
    {
        foreach (self::foreign($type) as $field) {
            $request->request->remove($field);
            $request->query->remove($field);
            $request->files->remove($field);
        }
    }
}
