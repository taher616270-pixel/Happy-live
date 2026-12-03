<?php

declare(strict_types=1);

namespace Modules\Profile\Services;

use App\Helpers\Common;
use App\Helpers\WebPHelper;
use App\Jobs\ConvertImageToWebPJob;
use App\Models\User;
use Modules\Profile\Entities\ProfileGallary;

/** The two writes on a user's cover photos, shared by the app's profile update and the panel's user form: remove by id, add by file. */
final class CoverGallery
{
    /**
     * A photo is removed by naming its id: nothing is deleted by being left out of a list. The WebP job renames a row's file after the upload,
     * so a list of paths that is one save old would take the renamed rows with the one the user chose. Only the user's own rows.
     *
     * @param list<int> $ids
     */
    public static function remove(User $user, array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0));
        if ($ids === []) {
            return;
        }
        foreach ($user->images()->whereIn('id', $ids)->get() as $gone) {
            \App\Services\Media\MediaFileService::deleteImage($gone->img);
            $gone->delete();
        }
        $user->unsetRelation('images');
    }

    /** @param iterable<\Illuminate\Http\UploadedFile> $files */
    public static function add(User $user, iterable $files): void
    {
        foreach ($files as $file) {
            // The original is uploaded and given a row, and only then is the conversion queued with that row: the re-encode deletes the original, so a conversion that knows no row leaves a cover naming a deleted file.
            $path = Common::upload('profile', $file);
            $row = $user->images()->create(['img' => $path]);

            ConvertImageToWebPJob::dispatch($path, ProfileGallary::class, $row->id, 'img', WebPHelper::imageQuality('profile_image'))->onQueue('default');

            \App\Events\Users\UserActivity::dispatchAfterCommit((int) $user->id, 'images', 'profile');
        }
        $user->unsetRelation('images');
    }
}
