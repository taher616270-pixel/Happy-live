<?php

declare(strict_types=1);

namespace Modules\Profile\Services;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * The picture on the profile row, written from the places a user is saved: a photo posted with the user form is stored on the profile
 * (User saving), and a user with a name and no picture gets the letter picture (User saved). Idempotent: an existing picture is never
 * overwritten by the letter one, and the official/system account is skipped.
 */
final class ProfilePicture
{
    public static function storePostedPhoto(User $user): void
    {
        $file = request()->file('photo');

        if (! $file instanceof \Illuminate\Http\UploadedFile) {
            return;
        }

        $profile = $user->profile()->first();
        if (! $profile) {
            return;
        }

        // A photo posted with a user save by anyone but the panel's staff is a person's own picture: an animated one is the VIP privilege (22), and without it the old picture stays.
        if (\Encore\Admin\Facades\Admin::user() === null && \Modules\Profile\Support\AnimatedPicture::refusedFile($user, $file)) {
            return;
        }

        $newCount = ProfileAvatarStore::nextCount($user);

        $url = \App\Services\Media\MediaFileService::uploadProfileUser('avatars', $file, $profile->id, $newCount);

        if ($profile->avatar && Storage::exists($profile->avatar)) {
            Storage::delete($profile->avatar);
        }

        $profile->update(['avatar' => $url]);
        ProfileAvatarStore::optimizeLater($url, 'avatars', (int) $profile->id);
    }

    public static function ensureLetter(User $user): void
    {
        if (in_array((int) $user->id, config('letter_avatar.excluded_user_ids', []), true)) {
            return;
        }

        // a person still at the details screen is asked for a picture of his own: a letter must not fill the place (it would count as one)
        if ((bool) ($user->getAttributes()['is_first_login'] ?? false)) {
            return;
        }

        $name = trim((string) ($user->getAttributes()['name'] ?? ''));
        if ($name === '') {
            return;
        }

        $profile = $user->profile()->first();
        if (! $profile || ! empty($profile->avatar)) {
            return;
        }

        $path = app(\App\Services\LetterAvatarService::class)->generate('avatars', $name, $user->id);

        if ($path) {
            // a user who was created a moment ago is connected nowhere: his first picture is written without the model's events, so creating a user schedules no identity push
            // (a letter given later, to a user who exists, goes through update() and is pushed like any other change of the picture)
            if ($user->wasRecentlyCreated) {
                $profile->forceFill(['avatar' => $path])->saveQuietly();

                return;
            }
            $profile->update(['avatar' => $path]);
        }
    }
}
