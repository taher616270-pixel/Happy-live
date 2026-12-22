<?php

namespace Modules\Profile\Services;

use App\Helpers\Common;
use Illuminate\Http\Request;
use App\Http\Resources\Api\V1\UserResource as V1UserResource;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Repositories\ProfileRepository;
use App\Domain\Repositories\UserRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class ProfileService
{
    protected $profileRepo;
    protected $userRepository;

    public function __construct(ProfileRepository $profileRepo, UserRepository $userRepository)
    {
        $this->profileRepo = $profileRepo;
        $this->userRepository = $userRepository;
    }

    public function updateProfile(Request $request)
    {
        $data = [];

        // phone, email and firebase_uid are identity (the login lookups key off them): written only by the verified paths, never by this mass update.
        $fields = ['bio'];
        foreach ($fields as $field) {
            if ($request->has($field) && !empty($request->$field)) {
                $data[$field] = $request->$field;
            }
        }
        $user = $this->profileRepo->updateUser($request->user(), $data);

        // the profile row (the picture and the bio live on it; the date of birth and the country are written through profile.rules, below)
        $profile = Profile::query()->firstOrCreate(['user_id' => $request->user()->id])->fresh();

        // No photo sent and none on file: the server gives a default picture
        // and lets the person in, instead of stopping the first-info form.
        if (!$request->hasFile('image') && empty($profile->avatar) && empty($profile->img ?? null)) {
            $defaultPath = 'avatars/default-' . (int) $user->id . '.png';
            \App\Services\Media\MediaFileService::putBytes($defaultPath, self::defaultAvatarBytes());
            $this->profileRepo->updateAvatar($profile, $defaultPath);
        }

        if ($request->hasFile('image')) {

            $img = $request->file('image');

            // Validated first: the paywall below decides on the mime read from the file's own bytes.
            $validation = Common::validateMedia($img, 'profile');
            if (!$validation['valid']) {
                throw new \App\Exceptions\CValidationException($validation['error']);
            }

            // Animated avatars are a VIP feature (VIP privilege 22): the check reads the verified mime, never the upload's name.
            if (\Modules\Profile\Support\AnimatedPicture::refusedFile($user, $img)) {
                throw new \App\Exceptions\CValidationException(__('profile::api_responses.gifImage'));
            }

            ProfileAvatarStore::nextCount($user);

            // saved first, optimised after: the job moves the row it finds, so the row names the original before any job can run
            $imagePath = \App\Services\Media\MediaFileService::upload('avatars', $img);

            $this->profileRepo->updateAvatar($profile, $imagePath);
            ProfileAvatarStore::optimizeLater($imagePath, 'avatars', (int) $profile->id);
        }

        if ($request->has('old_multi_image')) {
            $newImages =  explode(',', $request->old_multi_image);

            $existingImages = $user->images()->pluck('img')->toArray();

            $imagesToDelete = array_diff($existingImages, $newImages);

            foreach ($imagesToDelete as $image) {
                // MediaFileService::deleteImage(), never the bare Storage facade: profile images live on the web-served disk. The stored value already carries the folder (avatars/ab12.jpg).
                \App\Services\Media\MediaFileService::deleteImage($image);
                $user->images()->where('img', $image)->delete();
            }
        }
        CoverGallery::remove($user, (array) $request->input('delete_multi_image', []));
        if ($request->hasFile('new_multi_image')) {
            // An animated cover is the same VIP privilege as an animated avatar (22): all the files are read before any is stored.
            foreach ((array) $request->file('new_multi_image') as $cover) {
                if ($cover instanceof \Illuminate\Http\UploadedFile && \Modules\Profile\Support\AnimatedPicture::refusedFile($user, $cover)) {
                    throw new \App\Exceptions\CValidationException(__('profile::api_responses.gifImage'));
                }
            }
            CoverGallery::add($user, $request->file('new_multi_image'));
        }

        // the answer to this save lists the gallery as it is now, not as an earlier read of the relation held it
        $request->user()->unsetRelation('images');
        $user->unsetRelation('images');
    }

    /** A plain silhouette on a soft ground, drawn here so no asset has to ship. */
    private static function defaultAvatarBytes(): string
    {
        $im = imagecreatetruecolor(512, 512);
        $bg = imagecolorallocate($im, 226, 232, 240);
        imagefill($im, 0, 0, $bg);
        $fg = imagecolorallocate($im, 148, 163, 184);
        imagefilledellipse($im, 256, 200, 180, 180, $fg);
        imagefilledellipse($im, 256, 470, 340, 260, $fg);
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    public function showProfile($me, $id)
    {
        $user = $this->userRepository->findUserForProfile($id);

        // a visit only when the screen asks to count it (is_visit, as the other two ways in do): any other read is silent, with no row and no push
        if ($user && $me->id !== $user->id && request()->is_visit == 'true') {
            event(new \App\Events\Users\ProfileOpened((int) $me->id, (int) $user->id, \App\Events\Users\ProfileOpened::LOG));
        }

        if ($user) {
            // extensions.<slug> next to the core fields, filled by the features (ProfileFields), seen as $me sees them
            $data = (new V1UserResource($user))->resolve(request());
            $data['extensions'] = \Modules\Profile\Support\ProfileFields::forUser($user, (int) $me->id);

            return Common::apiResponse(true, '', $data, 200);
        }
        return Common::apiResponse(false, 'user not found', [], 404);
    }
}
