<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 * Common::upload/webDisk/validateMedia are still one-line delegators to this
 * class (kept for their call-site counts); uploadProfileUser, deleteImage,
 * uploadOptimized and getImageUrl were fully retired from Common and every
 * caller repointed here directly.
 */
class MediaFileService
{
    public static function webDisk(): string
    {
        $default = (string) config('filesystems.default', 'local');
        $hasUrl  = (bool) config('filesystems.disks.' . $default . '.url');

        return $hasUrl ? $default : 'public';
    }

    /**
     * A file over the limit is the user's input being refused, not a server fault: a validation error (422) on the field that carried the file,
     * so a panel form goes back with the message under the field and an api/* request answers the JSON 422.
     */
    private static function tooLarge(\Illuminate\Http\UploadedFile $file, int $maxSizeMB): \Illuminate\Validation\ValidationException
    {
        $field = 'file';
        $walk = function (array $files, string $prefix) use (&$walk, $file, &$field): bool {
            foreach ($files as $key => $value) {
                $name = $prefix === '' ? (string) $key : $prefix . '.' . $key;
                if ($value === $file) {
                    $field = $name;

                    return true;
                }
                if (is_array($value) && $walk($value, $name)) {
                    return true;
                }
            }

            return false;
        };
        $walk(request()->allFiles(), '');

        return \Illuminate\Validation\ValidationException::withMessages([
            $field => __('File size exceeds maximum allowed size of :max', ['max' => $maxSizeMB . 'MB']),
        ]);
    }
    public static function upload($folder, $file, $disk = null, array $allowedMimes = [], int $maxSizeMB = 25)
    {
        // Validate file is uploaded file instance
        if (!($file instanceof \Illuminate\Http\UploadedFile)) {
            throw new \Exception('Invalid file upload');
        }

        // Check if file is valid
        if (!$file->isValid()) {
            throw new \Exception('Invalid file upload');
        }

        $maxSize = $maxSizeMB * 1024 * 1024;
        if ($file->getSize() > $maxSize) {
            throw self::tooLarge($file, $maxSizeMB);
        }

        if (empty($allowedMimes)) {
            $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        }

        $mimeType = $file->getMimeType();

        if (!in_array($mimeType, $allowedMimes)) {
            \Illuminate\Support\Facades\Log::warning('Common::upload rejected MIME type', [
                'mime' => $mimeType,
                'extension' => $file->getClientOriginalExtension(),
                'size' => $file->getSize(),
                'allowed' => $allowedMimes,
            ]);
            // The allowed set is per-caller (one caller sends video and audio lists,
            // another sends the video list), so the message has to name what this
            // call actually accepts instead of always saying "images".
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                422,
                'Invalid file type. Allowed: ' . implode(', ', $allowedMimes)
            );
        }

        // Security: Map MIME type to safe extension (don't trust client extension)
        $safeExtension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            // Video. This list is not a widening - it is kept in step with the
            // callers' own validators. a feature's message service passes its
            // $videoMimes here, and every mime it lets through used to fall to
            // the default arm below and throw 'Unsupported file format', so a
            // video passed validation and then failed on upload. Anything
            // a caller's validator accepts, this has to be able to name.
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            'video/x-m4v' => 'm4v',
            'video/webm' => 'webm',
            'video/3gpp' => '3gp',
            'video/3gpp2' => '3g2',
            'video/x-msvideo' => 'avi',
            'video/x-matroska' => 'mkv',
            'video/mpeg' => 'mpeg',
            'video/ogg' => 'ogv',
            'audio/mpeg', 'audio/mp3' => 'mp3',
            'audio/wav', 'audio/x-wav', 'audio/wave' => 'wav',
            'audio/mp4', 'audio/x-m4a', 'audio/m4a' => 'm4a',
            'audio/aac', 'audio/x-aac' => 'aac',
            'audio/ogg', 'application/ogg' => 'ogg',
            'application/pdf' => 'pdf',
            default => throw new \Exception('Unsupported file format'),
        };

        // Generate secure filename using hash
        $hash = hash('sha256', Str::random(40) . microtime(true));
        $fileName = substr($hash, 0, 32) . '.' . $safeExtension;

        // Store file on the web-served disk (see Common::webDisk()): the configured
        // cloud disk unchanged, or 'public' on a white-label local
        // deploy — never the private 'local' root, where uploads would 404.
        $config = $disk ?: self::webDisk();
        self::ensureFolder($config, $folder);
        $shrunk = self::shrinkImageBytes($file, $mimeType);
        if ($shrunk !== null) {
            [$bytes, $ext] = $shrunk;
            $fileName = substr($hash, 0, 32) . '.' . $ext;
            Storage::disk($config)->put(self::joinPath($folder, $fileName), $bytes);
        } else {
            $file->storeAs(self::joinPath($folder), $fileName, $config);
        }

        return self::joinPath($folder, $fileName);
    }


    /**
     * A phone photo can arrive well over the old 5MB validation limit; the
     * server accepts it (25MB) and shrinks it here before storing, so the
     * stored avatar stays small whatever the client sent. Returns
     * [bytes, extension], or null to store the original untouched (small
     * files, GIFs, and anything GD cannot decode).
     */
    private static function shrinkImageBytes(\Illuminate\Http\UploadedFile $file, string $mimeType): ?array
    {
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true) || !extension_loaded('gd')) {
            return null;
        }
        $info = @getimagesize($file->getPathname());
        if ($info === false) {
            return null;
        }
        if ($file->getSize() <= 5 * 1024 * 1024 && $info[0] <= 2048 && $info[1] <= 2048) {
            return null;
        }
        $src = match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($file->getPathname()),
            'image/png' => @imagecreatefrompng($file->getPathname()),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file->getPathname()) : false,
            default => false,
        };
        if ($src === false) {
            return null;
        }
        // honour EXIF orientation so a portrait phone photo is not stored sideways
        if ($mimeType === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file->getPathname());
            $angle = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($angle !== 0) {
                $rotated = imagerotate($src, $angle, 0);
                if ($rotated !== false) {
                    imagedestroy($src);
                    $src = $rotated;
                }
            }
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, 1600 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        ob_start();
        imagejpeg($dst, null, 82);
        $bytes = (string) ob_get_clean();
        imagedestroy($dst);

        return $bytes === '' ? null : [$bytes, 'jpg'];
    }

    /** The upload folder is created before the file is stored: on a fresh deploy the disk root (storage/app/public) and the folder under it may not exist yet, and storing into a missing folder faults instead of creating it. */
    private static function ensureFolder(string $disk, string $folder): void
    {
        $folder = trim(str_replace('\\', '/', $folder), '/');
        if ($folder === '') {
            return;
        }
        $target = Storage::disk($disk);
        if (! $target->exists($folder)) {
            // a fresh container may ship the disk root read-only for the web user: loosen it and its parents where we own them, then create
            $root = (string) config('filesystems.disks.' . $disk . '.root', '');
            foreach ([$root, dirname($root)] as $dir) {
                if ($dir !== '' && is_dir($dir) && ! is_writable($dir)) {
                    @chmod($dir, 0777);
                }
            }
            $target->makeDirectory($folder);
        }
    }

    /** The stored upload path: always '/', whatever the OS separator is (a '\' in a stored value is refused by the Mall path guards). The disk writes the same path on both. */
    public static function joinPath(string $folder, ?string $fileName = null): string
    {
        $folder = rtrim(str_replace('\\', '/', $folder), '/');

        return $fileName === null ? $folder . '/' : $folder . '/' . $fileName;
    }

    public static function uploadProfileUser($folder, $file, $id, $count)
    {
        // Validate file is uploaded file instance
        if (!($file instanceof \Illuminate\Http\UploadedFile)) {
            throw new \Exception('Invalid file upload');
        }

        // Check if file is valid
        if (!$file->isValid()) {
            throw new \Exception('Invalid file upload');
        }

        // Security: Validate file size (10MB max)
        $maxSize = 26214400; // 25MB, shrunk before storing
        if ($file->getSize() > $maxSize) {
            throw self::tooLarge($file, 25);
        }

        // Security: Validate MIME type (images only)
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $mimeType = $file->getMimeType();

        if (!in_array($mimeType, $allowedMimes)) {
            throw new \Exception('Invalid file type. Only images (JPG, PNG, GIF, WebP) are allowed');
        }

        // Security: Map MIME type to safe extension (don't trust client extension)
        $safeExtension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            default => throw new \Exception('Unsupported image format'),
        };

        // Log suspicious activity if client extension doesn't match
        $clientExtension = strtolower($file->getClientOriginalExtension());
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if ($clientExtension && !in_array($clientExtension, $allowedExtensions)) {
            \Log::warning('Suspicious file extension detected in profile upload', [
                'client_extension' => $clientExtension,
                'mime_type' => $mimeType,
                'safe_extension' => $safeExtension,
                'user_id' => $id,
                'ip' => request()->ip()
            ]);
        }

        // Generate filename with user ID and safe extension
        $fileName = $id . '_' . $count . '.' . $safeExtension;

        // Store on the web-served disk (see Common::webDisk()) — not the default,
        // which on a local white-label deploy is the private storage/app root
        // where uploads would 404. See Common::upload() for the full rationale.
        self::ensureFolder(self::webDisk(), $folder);
        $shrunk = self::shrinkImageBytes($file, $mimeType);
        if ($shrunk !== null) {
            [$bytes, $ext] = $shrunk;
            $fileName = $id . '_' . $count . '.' . $ext;
            Storage::disk(self::webDisk())->put(self::joinPath($folder, $fileName), $bytes);
        } else {
            $file->storeAs(self::joinPath($folder), $fileName, self::webDisk());
        }
        return self::joinPath($folder, $fileName);
    }

    /** Write bytes to a path of the web-served disk (or the named one): the one door for code that has bytes, not an upload. */
    public static function putBytes(string $path, string $bytes, ?string $disk = null, ?string $visibility = null): void
    {
        $target = Storage::disk($disk ?? self::webDisk());
        $dir = trim(str_replace('\\', '/', dirname($path)), '/');
        if ($dir !== '' && $dir !== '.') {
            self::ensureFolder($disk ?? self::webDisk(), $dir);
        }
        $visibility === null ? $target->put($path, $bytes) : $target->put($path, $bytes, $visibility);
    }


    public static function deleteImage($filePath)
    {
        // Media is written on the web-served disk (see Common::upload), so deletes
        // must target the same disk — otherwise on a local white-label deploy the
        // default (private) disk is checked, the file is never found, and orphaned
        // uploads accumulate forever.
        $disk = self::webDisk();
        if (Storage::disk($disk)->exists($filePath)) {
            Storage::disk($disk)->delete($filePath);
            return true;
        }
        return false;
    }

    /**
     * ─────────────────────────────────────────────────────────────────
     *  Upload & Optimize Image/GIF (async via Queue)
     * ─────────────────────────────────────────────────────────────────
     *
     *  Usage:
     *    // Profile image → resize 512px, compress, WebP, generate thumbnail
     *    $path = MediaFileService::uploadOptimized('avatars', $img, 'avatar', Thing::class, $thing->id, 'avatar');
     *
     *    // Space cover → resize 1024px, compress, WebP
     *    $path = MediaFileService::uploadOptimized;
     *
     *    // General image → no model update, just optimize
     *    $path = MediaFileService::uploadOptimized('images', $file, 'general');
     *
     * @param string      $folder     Storage folder
     * @param mixed       $file       UploadedFile instance
     * @param string      $context    Optimization context: the label the caller gives what it uploads (general when none)
     * @param string|null $modelClass Model class to update after optimization (a model with a picture column)
     * @param int|null    $modelId    Model ID to update
     * @param string|null $column     Model column to store the new path
     * @param string|null $disk       Storage disk (null = default)
     * @return string|false           Storage path or false on failure
     */
    public static function uploadOptimized(
        string  $folder,
        $file,
        string  $context = 'general',
        ?string $modelClass = null,
        ?int    $modelId = null,
        ?string $column = null,
        ?string $disk = null
    ): string|false {
        if (!$file || !$file->isValid()) {
            return false;
        }

        // Step 1: Upload original immediately (fast response to user)
        $path = self::upload($folder, $file, $disk);

        if (!$path) {
            return false;
        }

        // Step 2: Dispatch optimization job to queue (async)
        \App\Jobs\OptimizeMediaJob::dispatch(
            storagePath: $path,
            folder: $folder,
            context: $context,
            modelClass: $modelClass,
            modelId: $modelId,
            column: $column,
        )->onQueue('optimization-images');

        return $path;
    }

    /**
     * Validate an uploaded image/GIF file before processing.
     *
     * Every decision here is taken on the file's CONTENT. The client filename
     * is not read at all: this used to gate on getClientOriginalExtension(),
     * which is how an animated GIF renamed .png walked through - the extension
     * said "png", so the callers' animated-avatar paywall never
     * fired and the file still landed on disk as a real .gif.
     *
     * Deliberately NOT an extension<->mime equality check. image_picker on
     * Android re-encodes what it hands us - ImageResizer picks PNG or JPEG from
     * bitmap.hasAlpha() - while keeping the ORIGINAL name, so an opaque
     * photo.png comes back as JPEG bytes still called .png. Space covers are
     * picked with imageQuality: 85, i.e. always through that re-encode, so an
     * equality rule would reject a large share of legitimate Android uploads.
     * The extension needs no authority anyway: Common::upload and
     * self::uploadProfileUser() both name the stored file from this same mime.
     *
     * `mime` and `extension` in the result are the verified values - callers
     * making a policy decision (paywalls, per-format limits) must read those,
     * never the upload's name.
     *
     * @param mixed  $file    UploadedFile
     * @param string $context the label the caller gives what it uploads (general when none)
     * @return array ['valid' => bool, 'error' => string|null, 'mime' => string|null, 'extension' => string|null]
     */
    public static function validateMedia($file, string $context = 'general'): array
    {
        $fail = fn (string $error, ?string $mime = null) => [
            'valid' => false, 'error' => $error, 'mime' => $mime, 'extension' => null,
        ];

        if (!$file instanceof \Illuminate\Http\UploadedFile) {
            return $fail(__('Not a valid upload file.'));
        }

        if (!$file->isValid()) {
            return $fail(__('Uploaded file is corrupted.'));
        }

        $mime = $file->getMimeType();
        $size = $file->getSize();

        // Content allow-list, and the extension the file will be STORED under.
        $safeExtension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
            default      => null,
        };
        if ($safeExtension === null) {
            return $fail(__('Invalid MIME type: :mime', ['mime' => $mime]), $mime);
        }

        // Size limits, keyed on the real format rather than the claimed one.
        $maxSize = ($safeExtension === 'gif') ? 8 * 1024 * 1024 : 25 * 1024 * 1024;
        if ($size > $maxSize) {
            $maxMB = $maxSize / 1024 / 1024;
            return $fail(__('File too large. Max: :max', ['max' => $maxMB . 'MB']), $mime);
        }

        // Verify image readable
        $info = @getimagesize($file->getPathname());
        if ($info === false) {
            return $fail(__('File is not a valid image.'), $mime);
        }

        // Two independent content readers must agree. finfo (getMimeType) is
        // what names the stored file and what a paywall reads; getimagesize is
        // what the optimiser decodes with. A polyglot that splits them would
        // otherwise be gated as one format and processed as another.
        if (($info['mime'] ?? null) !== $mime) {
            return $fail(__('File content is ambiguous and was rejected.'), $mime);
        }

        // Max dimensions
        if ($info[0] > 12000 || $info[1] > 12000) {
            return $fail(__('Image dimensions too large. Max: 12000px.'), $mime);
        }

        return ['valid' => true, 'error' => null, 'mime' => $mime, 'extension' => $safeExtension];
    }

    /**
     * ─────────────────────────────────────────────
     *  🖼️ Get Image URL with version support
     * ─────────────────────────────────────────────
     *  Convention-based: builds version path from original path
     *
     *  Original: avatars/abc123.webp
     *  Thumb:    avatars/versions/abc123_thumb.webp
     *  Medium:   avatars/versions/abc123_medium.webp
     *  Large:    avatars/versions/abc123_large.webp
     *
     * @param string|null $path    Original storage path
     * @param string      $size    Size: 'original', 'thumb', 'medium', 'large'
     * @return string              Full URL or empty string
     */
    public static function getImageUrl(?string $path, string $size = 'medium'): string
    {
        if (!$path) {
            return '';
        }
        // the disk the files were written to (see webDisk()), not the framework default: on an install whose default is the private 'local'
        // root the version never exists there, so every card was given the full picture
        $disk = Storage::disk(self::webDisk());
        if ($size === 'original') {
            return $disk->url($path);
        }
        $pathInfo = pathinfo($path);
        if (!isset($pathInfo['extension'])) {
            return $disk->url($path);
        }
        $versionPath = $pathInfo['dirname'] . '/versions/'
            . $pathInfo['filename'] . '_' . $size . '.webp'; // the job writes every size as WebP, whatever the original was (a .png avatar's thumb is not x_thumb.png)
        // Check if exists, fallback to original
        if ($disk->exists($versionPath)) {
            return $disk->url($versionPath);
        }
        return $disk->url($path);
    }

}
