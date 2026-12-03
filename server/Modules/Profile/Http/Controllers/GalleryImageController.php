<?php

namespace Modules\Profile\Http\Controllers;

use App\Helpers\Common;
use App\Helpers\WebPHelper;
use App\Http\Controllers\Controller;
use App\Jobs\ConvertImageToWebPJob;
use Modules\Profile\Entities\ProfileGallary;
use Illuminate\Http\Request;

/** Replace one picture of the profile gallery (POST update-user-image/{image_id}). */
class GalleryImageController extends Controller
{
    /**
     * Replace one picture of the caller's profile gallery.
     *
     * The row is resolved BEFORE anything is written, so a slot the caller does not own (or one already deleted from another device) is
     * refused without touching the disk. The picture being replaced is deleted only once the row is on the new one.
     * The limits are those of Common::upload(), the same as the add path in ProfileService.
     */
    public function update_user_multi_images($id, Request $request)
    {
        $user = $request->user();

        $request->validate([
            'new_multi_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        $galleryImage = $user->images()->whereKey($id)->first();

        if (!$galleryImage) {
            return Common::apiResponse(false, __('profile::api_responses.requested_data_not_found'), null, 404);
        }

        // An animated cover is the same VIP privilege as an animated avatar (22), read from the file's bytes.
        if (\Modules\Profile\Support\AnimatedPicture::refusedFile($user, $request->file('new_multi_image'))) {
            return Common::apiResponse(false, __('profile::api_responses.gifImage'), null, 422);
        }

        try {
            $imagePath = Common::upload('profile', $request->file('new_multi_image'));
        } catch (\Exception $exception) {
            // A refusal of the file says why in its own words: a plain \Exception thrown on purpose, a ValidationException (over the size limit, with the size in it),
            // an HttpException (a type this call does not accept, naming the ones it does). Anything else (a storage or image library fault) is internal.
            $message = \App\Support\Errors\SafeRefusal::message($exception)
                ?? ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpException ? $exception->getMessage() : null);
            if ($message === null) {
                \Log::error('UserController: profile image upload failed', [
                    'class' => get_class($exception),
                    'error' => $exception->getMessage(),
                ]);
                return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 400);
            }
            return Common::apiResponse(false, $message, null, 400);
        }

        $previousPath = $galleryImage->img;

        try {
            if (!ProfileGallary::where('id', $id)->where('user_id', $user->id)->update(['img' => $imagePath])) {
                throw new \Exception('Error updating image Or image not found');
            }
        } catch (\Exception $exception) {
            // The row did not take the new path, so nothing will read the file just written: it goes with the failed write.
            \App\Services\Media\MediaFileService::deleteImage($imagePath);

            return Common::apiResponse(false, __('profile::api_responses.requested_data_not_found'), null, 404);
        }

        \App\Services\Media\MediaFileService::deleteImage($previousPath);

        // The same WebP re-encode as the add path; the job owns the row and moves it before it deletes anything.
        ConvertImageToWebPJob::dispatch(
            $imagePath,
            ProfileGallary::class,
            $galleryImage->id,
            'img',
            WebPHelper::imageQuality('profile_image'),
        )->onQueue('default');

        return Common::apiResponse(true, 'successful', [], 200);
    }
}
