<?php

namespace Modules\Mall\Admin\Support;

use Modules\Mall\Enums\WareKind;
use Modules\Mall\Enums\WareType;
use Illuminate\Http\Request;

/**
 * Which fields a product form shows for a ware type (voice-room/meow-live-backend#737, owner 2026-10-09): a product form offers
 * what its type reads and nothing else. The inventory behind the table is on the issue: every column here is one the API or
 * the app really reads for that type.
 *
 * The form is built from this (WareController, WareVipController) and the same table decides which posted fields are dropped
 * on save, so a request made without the page cannot write a column the type has no use for.
 */
final class WareFormFields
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
        28 => [self::PICTURE, self::ANIMATION, self::HALF],
        // the kinds the features sell through the store: a picture only, and a pair of pictures (open and locked) with no half, key or key list
        30 => [self::PICTURE],
        31 => [self::PICTURE, self::ANIMATION],
    ];

    /** the kinds whose two pictures are both needed: the product is the pair, one without the other is broken */
    private const BOTH_PICTURES = [31];

    /** a kind this table does not know (an old row of another kind) keeps the fields the form always had for it */
    private const LEGACY = [self::PICTURE, self::ANIMATION, self::HALF, self::KEY, self::KEY_JSON];

    /** @var array<string, string> group => the column that holds an uploaded file (the other columns of a group hold a flag, a type or text) */
    private const FILE_COLUMNS = [
        self::PICTURE => 'show_img',
        self::ANIMATION => 'img2',
    ];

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
        if (isset(self::BY_TYPE[$type])) {
            return self::BY_TYPE[$type];
        }

        $case = WareType::tryFrom($type);
        if ($case !== null && $case->kind() === WareKind::Behaviour) {
            return [];
        }

        return self::LEGACY;
    }

    /**
     * @param  int[]  $types  the kinds the form can be built for
     * @return array<string, string[]> type => the groups of fields it shows (what the one product form switches between when the type is picked)
     */
    public static function map(array $types): array
    {
        $out = [];
        foreach ($types as $type) {
            $out[(string) $type] = self::groups($type);
        }

        return $out;
    }
    /** @return array<string, string[]> group => the posted fields it owns (the one product form shows or hides the rows of these controls) */
    public static function columns(): array
    {
        return self::COLUMNS;
    }

    /** true when the kind needs both pictures (show_img and img2) before it can be saved */
    public static function needsBothPictures(int|string|null $type): bool
    {
        return is_numeric($type) && in_array((int) $type, self::BOTH_PICTURES, true);
    }

    public static function has(int|string|null $type, string $group): bool
    {
        return in_array($group, self::groups($type), true);
    }

    /**
     * @return string[] the columns the type keeps an uploaded file in: what a deleted product of this type leaves on the disk (a delete
     *                  carries no form, and a batch holds products of several types, so the type of the row decides)
     */
    public static function fileColumns(int|string|null $type): array
    {
        $columns = [];
        foreach (self::FILE_COLUMNS as $group => $column) {
            if (self::has($type, $group)) {
                $columns[] = $column;
            }
        }

        return $columns;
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
