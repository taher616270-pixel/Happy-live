<?php

namespace App\Admin\Controllers\Concerns;

use App\Helpers\Common;
use Illuminate\Support\Facades\Storage;

/**
 * Removing user-uploaded media from the panel, for real.
 *
 * Deleting from the panel must be real: a moderator taking
 * down reported content must take down the file too. A destroy() that deletes
 * only the row leaves the object serving from the media disk at a URL that is
 * still guessable and still shared, so the content the operator believes they
 * removed is still online.
 *
 * The paths handed in here come out of columns that were written from an app
 * request (a stored url is stored from the request body with no validation beyond
 * 'required'), so a value can be attacker-chosen. A path is therefore only
 * deleted when it is a plain relative object name inside the media tree —
 * anything with a traversal segment, a leading slash, a scheme, or a character
 * outside the safe set is skipped rather than deleted. Skipped, not rejected:
 * moderation must not become blockable by uploading a crafted path.
 *
 * Call this AFTER the transaction commits. A rolled-back delete that has
 * already unlinked the file leaves a live row pointing at nothing, which is
 * worse than the orphan file this exists to prevent.
 */
trait DeletesStoredMedia
{
    protected function deleteStoredObjects(array $objects): void
    {
        $disk = Storage::disk(Common::webDisk());

        foreach (array_unique(array_filter($objects)) as $object) {
            $name = trim((string) $object);

            if ($name === ''
                || str_contains($name, '..')
                || str_starts_with($name, '/')
                || preg_match('#[^A-Za-z0-9_\-./]#', $name)
            ) {
                continue;
            }

            $disk->delete($name);
        }
    }
}
