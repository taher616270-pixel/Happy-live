<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profile\ProfileNameRequest;
use App\Http\Resources\Api\V1\UserResource as V1UserResource;
use App\Support\ProfileUpdateParts;
use Exception;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * POST profile/update: the name and the gender are the profile fields of the base. Anything else the app posts (a photo, bio, birthday...)
 * is read by the feature that owns it through ProfileUpdateParts, and ignored when no installed feature does.
 */
class ProfileNameController extends Controller
{
    public function update(ProfileNameRequest $request)
    {
        $me = $request->user();

        // The web first-info form shows the picked day first (25-12-2001),
        // in Arabic-Indic digits on an Arabic build (٢٥-١٢-٢٠٠١), and some
        // builds send it exactly as shown; read that order here in the base
        // and hand the profile feature Y-m-d, instead of refusing the
        // submit. (Editing the profile module itself breaks its signed hash
        // and the registry then refuses profile and voice_rooms with it.)
        $birthday = $request->input('birthday');
        if (is_string($birthday)) {
            $ascii = strtr(trim($birthday), [
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            ]);
            if (preg_match('/\A(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})\z/D', $ascii, $m) === 1) {
                $request->merge(['birthday' => sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])]);
            } elseif ($ascii !== trim($birthday)) {
                $request->merge(['birthday' => $ascii]);
            }
        }

        $validator = Validator::make($request->all(), ProfileUpdateParts::checks($me, $request));
        if ($validator->fails()) {
            // The one error body, with every field named in `fields`: the app
            // shows the field's own message instead of a bare generic toast.
            return \App\Errors\AppError::validation($validator->errors());
        }

        try {
            $data = [];
            // the push token rides on the sign-up call too
            foreach (['name', 'notification_id'] as $field) {
                if ($request->has($field) && !empty($request->$field)) {
                    $data[$field] = $request->$field;
                }
            }
            // a name carries no control or invisible formatting characters (a right-to-left override would pass as another name)
            if (isset($data['name'])) {
                $clean = trim((string) preg_replace('/[\p{Cf}\x00-\x1F\x7F]+/u', '', (string) $data['name']));
                if ($clean === '') {
                    unset($data['name']);
                } else {
                    $data['name'] = $clean;
                }
            }
            if (isset($data['notification_id'])) {
                \App\Support\PushToken::releaseFromOthers($data['notification_id'], (int) $me->id);
            }
            // the gender is taken once, by the sign-up call (0 female, 1 male); a later call that names the same one changes nothing, and one that
            // names another is refused: only the panel changes a person's gender afterwards
            $validated = $request->validated();
            if (array_key_exists('gender', $validated)) {
                // is the gender already chosen? An installed feature that keeps that fact answers `user.gender_locked` (true/false) for the user; nobody
                // answering (or null), the base's own judgement stands: only a first-login account may still choose
                $locked = \App\Support\FeatureCalls::call('user.gender_locked', null, $me);
                if (! ($locked ?? ! (bool) $me->is_first_login)) {
                    $data['gender'] = $validated['gender'];
                } elseif ($validated['gender'] !== null && (string) $validated['gender'] !== (string) ($me->getAttributes()['gender'] ?? '')) {
                    return Common::apiResponse(0, __('api_responses.validation_error'), ['gender' => [__('The gender is chosen once, at sign-up.')]]);
                }
            }
            $me->update($data);

            ProfileUpdateParts::saved($me, $request, $validated);

            // No photo sent and none on file: the server gives the approved
            // default picture for the chosen gender and lets the person in,
            // instead of stopping the first-info form. This lives in the
            // base, not the profile module, so the module stays the signed
            // build its feature:install verifies.
            if (! $request->hasFile('image') && \Illuminate\Support\Facades\Schema::hasTable('profiles')) {
                $profile = \Illuminate\Support\Facades\DB::table('profiles')->where('user_id', $me->id)->first();
                if ($profile === null || (empty($profile->avatar) && empty($profile->img ?? null))) {
                    $defaultPath = 'avatars/default-' . (int) $me->id . '.jpg';
                    \App\Services\Media\MediaFileService::putBytes(
                        $defaultPath,
                        \App\Services\Media\DefaultAvatars::bytes((int) ($request->input('gender', $me->gender ?? 1)))
                    );
                    \Illuminate\Support\Facades\DB::table('profiles')->updateOrInsert(
                        ['user_id' => $me->id],
                        ['avatar' => $defaultPath, 'updated_at' => now()]
                    );
                }
            }

            // the first-entry flag comes down only when nothing is missing any more (what the features ask; a feature that cannot say keeps it up)
            if ((bool) $me->is_first_login && ! \App\Support\Identity\FirstInfo::stillMissing($me->refresh())) {
                $me->update(['is_first_login' => 0]);
            }

            return Common::apiResponse(true, __('profile updated successfully'), new V1UserResource($me), 200);
        } catch (\App\Exceptions\CValidationException $e) {
            // a refusal caused by what the user sent (a moving picture without the VIP privilege, a file of the wrong type or size, a missing date of birth): the app shows its translated message, with the status it carries (422)
            return Common::apiResponse(false, $e->getMessage(), null, $e->getStatusCode());
        } catch (Exception $e) {
            // #380: anything else is a fault of the server (a QueryException, a bare \Exception from a deeper layer): the user gets a generic text, the real one goes to the log only.
            \Log::error('ProfileNameController::update failed', [
                'class' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 500);
        }
    }

    /**
     * #661: the app re-registers its FCM token mid-session (it can rotate).
     * Identity is the token's user only; any user_id in the body is ignored.
     */
    public function notificationId(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'notification_id' => ['required', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return Common::apiResponse(false, __('api_responses.validation_error'), $validator->errors(), 422);
        }

        \App\Support\PushToken::releaseFromOthers($request->input('notification_id'), (int) $request->user()->id);
        User::where('id', $request->user()->id)
            ->update(['notification_id' => $request->input('notification_id')]);

        return Common::apiResponse(true, __('profile updated successfully'), null, 200);
    }
}
