<?php

declare(strict_types=1);

namespace Modules\Profile\Services;

use App\Helpers\Common;
use Modules\Profile\Entities\Profile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

use function request;

/**
 * The picture a new account brings with it (a file or an https address, as the sign-up with Google posts it): checked, stored and written
 * on the user's profile row. It lives with the profile feature; the sign-up asks it through the FeatureCalls name profile.store_avatar and
 * a server without the feature simply keeps no picture.
 */
final class ProfileAvatarStore
{
    /**
     * @throws \Exception
     */
    public function store(array $request, array $data, User $user): ?Profile
    {
        if (!isset($request['image'])) {
            return null;
        }

        if ($request['image'] instanceof UploadedFile) {
            return $this->storeUploaded($request['image'], $user);
        }

        if (is_string($request['image']) && !empty($request['image'])) {
            return $this->storeFromUrl($request['image'], $user);
        }

        return null;
    }

    private function storeUploaded(UploadedFile $image, User $user): Profile
    {
        $validation = Common::validateMedia($image, 'profile');
        if (!$validation['valid']) {
            throw new \App\Exceptions\CValidationException($validation['error']);
        }

        // Animated avatars are a VIP feature (VIP privilege 22): the check reads the verified mime, never the upload's name; GIF in chat stays free.
        if (\Modules\Profile\Support\AnimatedPicture::refusedFile($user, $image)) {
            throw new \App\Exceptions\CValidationException(__('profile::api_responses.gifImage'));
        }

        $profile = $this->getOrCreateProfile($user);

        $path = \App\Services\Media\MediaFileService::uploadProfileUser(
            'profile',
            $image,
            $profile->id,
            $user->profile_count
        );

        $profile->update(['avatar' => $path]);
        self::optimizeLater($path, 'profile', (int) $profile->id);

        return $profile;
    }

    private function storeFromUrl(string $url, User $user): ?Profile
    {
        try {
            $validation = \App\Helpers\UrlValidator::validateUrl($url, true);

            if (!$validation['valid']) {
                Log::warning('SSRF attempt blocked in registration', [
                    'url' => $url,
                    'error' => $validation['error'],
                    'user_id' => $user->id,
                    'ip' => request()->ip()
                ]);
                return null;
            }

            if (!str_starts_with($url, 'https://')) {
                Log::warning('Non-HTTPS URL blocked in registration', [
                    'url' => $url,
                    'user_id' => $user->id,
                    'ip' => request()->ip()
                ]);
                return null;
            }

            $response = Http::timeout(10)
                ->withOptions([
                    'verify' => true,
                    'allow_redirects' => [
                        'max' => 2,
                        'strict' => true
                    ]
                ])
                ->get($url);

            if (!$response->successful() || empty($response->body())) {
                Log::warning('Failed to download image', [
                    'url' => $url,
                    'status' => $response->status()
                ]);
                return null;
            }

            $contentType = $response->header('Content-Type');
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            if (!$contentType || !in_array(strtolower($contentType), $allowedTypes)) {
                Log::warning('Invalid image content type from URL', [
                    'url' => $url,
                    'content_type' => $contentType,
                    'user_id' => $user->id
                ]);
                return null;
            }

            $body = $response->body();
            if (strlen($body) > 10485760) {
                Log::warning('Image from URL exceeds size limit', [
                    'url' => $url,
                    'size' => strlen($body),
                    'user_id' => $user->id
                ]);
                return null;
            }

            // The Content-Type is asserted by the server the URL points at: everything from here decides on the bytes downloaded.
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: '';

            $safeExtension = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/gif'  => 'gif',
                'image/webp' => 'webp',
                default      => null,
            };

            if ($safeExtension === null) {
                Log::warning('Image from URL failed content sniffing', [
                    'url' => $url,
                    'declared_content_type' => $contentType,
                    'sniffed_mime' => $mime,
                    'user_id' => $user->id
                ]);
                return null;
            }

            // An animated avatar is a VIP feature (VIP privilege 22): the image is refused, never the registration (an account without a picture is a smaller harm than none).
            if (\Modules\Profile\Support\AnimatedPicture::refusedBytes($user, $body)) {
                Log::warning('Animated avatar from URL refused: user does not hold the animated-picture privilege', [
                    'url' => $url,
                    'user_id' => $user->id
                ]);
                return null;
            }

            $profile = $this->getOrCreateProfile($user);

            $fileName = "{$profile->id}_{$user->profile_count}.{$safeExtension}";
            $path = "avatars/{$fileName}";

            // Written on the web-served disk (Common::webDisk()), not the default one, so the avatar is reachable by the app.
            Storage::disk(\App\Helpers\Common::webDisk())->put($path, $body);

            Log::info('Stored profile image from URL', [
                'user_id' => $user->id,
                'path' => $path,
                'mime' => $mime
            ]);

            $profile->update(['avatar' => $path]);
            self::optimizeLater($path, 'avatars', (int) $profile->id);

            return $profile;
        } catch (\Throwable $e) {
            Log::error('Image URL upload failed', [
                'user_id' => $user->id,
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
    /**
     * The next number of a user's pictures (it is in the file name: a new picture is a new address). The add and the read are one transaction, so the
     * row lock of the add holds until the read and two uploads of one user never read the same number; the model carries it as it is stored.
     */
    public static function nextCount(User $user): int
    {
        $count = \Illuminate\Support\Facades\DB::transaction(function () use ($user) {
            User::query()->whereKey($user->id)->increment('profile_count');

            return (int) User::query()->whereKey($user->id)->value('profile_count');
        });
        $user->setAttribute('profile_count', $count);
        $user->syncOriginalAttribute('profile_count');

        return $count;
    }

    /**
     * The picture saved is the original: the thumb, medium and large (and the webp) are made by the queue after the row is saved and the
     * transaction around it is committed, so the job never moves the row before the row exists and a rolled back save leaves no job.
     */
    public static function optimizeLater(string $path, string $folder, int $profileId): void
    {
        \App\Jobs\OptimizeMediaJob::dispatch(
            storagePath: $path,
            folder: $folder,
            context: 'avatar',
            modelClass: Profile::class,
            modelId: $profileId,
            column: 'avatar',
        )->onQueue('optimization-images')->afterCommit();
    }

    private function getOrCreateProfile(User $user): Profile
    {
        self::nextCount($user);
        $user->load('profile');

        return $user->profile ?? Profile::create([
            'user_id'  => $user->id,
        ]);
    }
}
