<?php

declare(strict_types=1);

namespace Modules\Levels\Support;

use App\Support\FeatureCalls;
use Illuminate\Support\Collection;
use Modules\Levels\Entities\LevelTier;

/**
 * The picture of a level: the ONE reader of "which picture does this level of this ladder have" and of "what shape is it". GET levels/identity (the picture
 * of each user of a screen) and GET levels/catalog (every picture of every ladder, read once and kept by the app) both ask it, so a picture the catalog gives
 * for the number inside a user's `lv` attribute is the picture the identity answer gives for that user (the test that guards it: LevelCatalogMatchesIdentityTest).
 *
 * A catalog id is the ladder letter and the level: `s5` wealth (type 2), `r3` charm (type 1), `c2` charge (type 5, the add-on's). Level 0 of a ladder that has no
 * row for it is in the catalog with an empty picture: a user with no level is the most common user, the app must not ask the server about him.
 */
final class LevelPictures
{
    public const SENDER = 's';
    public const RECEIVER = 'r';
    public const CHARGE = 'c';

    /**
     * @param list<int> $types ladder types (1 charm, 2 wealth)
     * @param list<int>|null $levels only these levels, null = all
     * @return array<int,array<int,string>> type => level => stored picture path (the highest-exp row of a level wins, as it always did)
     */
    public static function tiers(array $types, ?array $levels = null): array
    {
        $query = LevelTier::query()->whereIn('type', $types);
        if ($levels !== null) {
            $query->whereIn('level', $levels);
        }
        $out = [];
        foreach ($query->orderBy('exp')->get(['type', 'level', 'img']) as $tier) {
            $out[(int) $tier->type][(int) $tier->level] = (string) $tier->img;
        }

        return $out;
    }

    /**
     * The three pictures of each user: two queries for the whole list, plus the add-on's own for the charge picture.
     *
     * @param Collection<int,\App\Models\User> $users with id, sender_level, received_level
     * @return array<int,array{sender:string,receiver:string,charge:string}> user id => pictures ('' for a ladder with none)
     */
    public static function forUsers(Collection $users): array
    {
        $levels = $users->flatMap(fn ($u) => [(int) $u->sender_level, (int) $u->received_level])->unique()->values()->all();
        $pictures = self::tiers([1, 2], $levels);
        $charge = (array) FeatureCalls::call('levels_charge.level_images', [], $users->pluck('id')->all());

        $out = [];
        foreach ($users as $user) {
            $out[(int) $user->id] = [
                'sender' => $pictures[2][(int) $user->sender_level] ?? '',
                'receiver' => $pictures[1][(int) $user->received_level] ?? '',
                'charge' => (string) ($charge[$user->id] ?? ''),
            ];
        }

        return $out;
    }

    /** @return array{img:string,aspect:float} */
    public static function entry(string $img): array
    {
        return ['img' => $img, 'aspect' => LevelPictureAspect::of($img)];
    }

    /** @return array<string,array{img:string,aspect:float}> id => picture and shape */
    public static function catalog(): array
    {
        $tiers = self::tiers([1, 2]);
        $ladders = [
            self::SENDER => $tiers[2] ?? [],
            self::RECEIVER => $tiers[1] ?? [],
            self::CHARGE => (array) FeatureCalls::call('levels_charge.level_pictures', []),
        ];

        $out = [];
        foreach ($ladders as $letter => $levels) {
            $levels += [0 => ''];
            ksort($levels);
            foreach ($levels as $level => $img) {
                $out[$letter . $level] = self::entry((string) $img);
            }
        }

        return $out;
    }
}
