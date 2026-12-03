<?php

declare(strict_types=1);

namespace Modules\Profile\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The cover photos of a user on the admin's user page: all of them, the last one added first, are the banner behind the avatar.
 */
final class CoverPhotos
{
    /** @return Collection<int, \Modules\Profile\Entities\ProfileGallary> newest first */
    private static function newestFirst(User $user): Collection
    {
        return $user->images->filter(fn ($cover) => (string) $cover->img !== '')->sortByDesc('id')->values();
    }

    /** @return list<string> the full links of all the covers, newest first (what the banner carousel slides through) */
    public static function all(User $user): array
    {
        return self::newestFirst($user)->map(fn ($cover) => self::absolute((string) getImagePath((string) $cover->img)))->values()->all();
    }

    /** a local disk gives "/storage/images/x": the link the panel draws names the host too, so a banner never depends on the page's base */
    private static function absolute(string $link): string
    {
        return preg_match('#^https?://#i', $link) === 1 ? $link : url($link);
    }

    /** the covers field of the panel's user form: the pictures the user has (each with a remove button posting `delete_cover[id]`) and the add box */
    public static function formField(User $user): string
    {
        $files = self::newestFirst($user)->map(fn ($cover) => ['url' => self::absolute((string) getImagePath((string) $cover->img)), 'remove' => 'delete_cover[' . $cover->id . ']'])->values()->all();

        return \Illuminate\Support\Facades\Blade::render(
            '<x-panel.file-field name="cover_files" id="cover_files" :label="__(\'Cover photos\')" image multiple :files="$files" />',
            ['files' => $files],
        );
    }
}
