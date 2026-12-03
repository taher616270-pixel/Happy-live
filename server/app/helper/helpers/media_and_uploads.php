<?php

use Encore\Admin\Admin;
use Illuminate\Support\Str;

// Split from app/helper/helpers.php.
// Uploads, image/video URL validation, and media rendering. Bodies
// unchanged, including the nested functions.

if (!function_exists('upload')) {
    function upload($file): ?string
    {
        $uniqueFileName = \App\Services\Media\MediaUploader::storedName($file, Str::random(20) . '_');
        $file->storeAs('videos', $uniqueFileName, 'public');
        return 'videos' . DIRECTORY_SEPARATOR . $uniqueFileName;
    }
}


if (!function_exists('getFileExtension')) {
    function getFileExtension($url)
    {
        return pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION);
    }
}

if (!function_exists('isImageExists')) {

    function isImageExists($url)
    {
        if (empty($url)) {
            return false;
        }

        return !empty(trim($url));
    }
}

if (!function_exists('httpImage')) {
    function httpImage($image)
    {
        // Security: Validate URL against SSRF attacks
        $validation = \App\Helpers\UrlValidator::validateUrl($image, true);

        if (!$validation['valid']) {
            \Log::warning('SSRF attempt blocked in httpImage()', [
                'url' => $image,
                'error' => $validation['error'],
                'ip' => request()->ip()
            ]);

            throw new \Exception('Invalid image URL: ' . $validation['error']);
        }

        // Only allow HTTPS for external images
        if (!str_starts_with($image, 'https://')) {
            throw new \Exception('Only HTTPS URLs are allowed for external images');
        }

        try {
            // Set timeout and size limits
            $response = http::timeout(10)
                ->withOptions([
                    'verify' => true, // Verify SSL certificates
                    'allow_redirects' => [
                        'max' => 2, // Limit redirects to prevent redirect-based SSRF
                        'strict' => true
                    ]
                ])
                ->get($image);

            if (!$response->successful()) {
                throw new \Exception('Failed to download image: HTTP ' . $response->status());
            }

            // Validate content type is an image
            $contentType = $response->header('Content-Type');
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            if (!$contentType || !in_array(strtolower($contentType), $allowedTypes)) {
                throw new \Exception('URL does not return a valid image type');
            }

            // Validate content size (max 10MB)
            $contentLength = $response->header('Content-Length');
            if ($contentLength && $contentLength > 10485760) {
                throw new \Exception('Image size exceeds 10MB limit');
            }

            $body = $response->body();
            if (strlen($body) > 10485760) {
                throw new \Exception('Downloaded image exceeds 10MB limit');
            }

            // Generate secure filename
            $hash = hash('sha256', $image . microtime(true));
            $extension = match ($contentType) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
                default => 'jpg',
            };

            $folder = 'images/' . substr($hash, 0, 32) . '.' . $extension;
            Storage::disk(\config('filesystems.default'))->put($folder, $body, [
                'CacheControl' => 'public, max-age=31536000',
                'visibility' => 'public'
            ]);

            return $folder;
        } catch (\Exception $e) {
            \Log::error('httpImage() failed', [
                'url' => $image,
                'error' => $e->getMessage(),
                'ip' => request()->ip()
            ]);

            throw new \Exception('Failed to process image URL: ' . $e->getMessage());
        }
    }
}

if (!function_exists('getImagePath')) {

    function getImagePath(?string $path = null): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        // a library a feature bundles (PublicAssetPaths) is served from the application itself, not from the media disk, so no deploy step has to copy it first
        if (\App\Support\PublicAssetPaths::matches($path)) {
            return asset($path);
        }

        return getDriverUrl() . '/' . $path;
    }
}

if (!function_exists('getDriverUrl')) {

    function getDriverUrl(): ?string
    {
        // URL of the default disk. With media on this server this is
        // the bucket URL. On a white-label deploy (FILESYSTEM_DRIVER=local) the
        // built-in 'local' disk has NO url key, so this resolves to null and
        // every getImagePath()/getDriverUrl() caller emits a broken relative
        // path ("images/x" instead of "/storage/images/x"). Fall back to the
        // 'public' disk url (APP_URL.'/storage'), which is where local media is
        // actually served from — keeping admin panels, event goals, charge
        // reports and notification images correct on local-driver clients.
        return config('filesystems.disks.' . \config('filesystems.default') . '.url')
            ?: config('filesystems.disks.public.url');
    }
}

if (!function_exists('adminAvatarTag')) {

    /**
     * Render an admin avatar as an <img> when a real avatar is uploaded,
     * otherwise a messaging-app-style colored circle with the first initial.
     * Presentation only — no data is written. $extraClass/$extraStyle let the
     * caller size it to match the surrounding markup (navbar vs. dropdown).
     */
    function adminAvatarTag(?string $imageUrl, ?string $name, ?string $email = null, string $extraClass = '', string $extraStyle = ''): string
    {
        // A "real" avatar is any resolvable URL that is NOT the packaged default.
        $isDefault = $imageUrl === null
            || $imageUrl === ''
            || str_contains($imageUrl, 'user2-160x160')
            || str_ends_with(rtrim($imageUrl, '/'), '/'); // getImagePath(null-ish) => ".../"

        if (!$isDefault) {
            return '<img src="' . e($imageUrl) . '" class="' . e(trim($extraClass . ' pnl-img')) . '" alt="User Image"' . panelImgVars($extraStyle) . '>';
        }

        $label = trim((string) ($name ?: $email ?: ''));
        $initial = $label !== '' ? mb_strtoupper(mb_substr($label, 0, 1)) : '?';

        // Stable per-name colour: one of the palette's eight avatar fills (--av-1 .. --av-8 of the panel's theme: Settings > App colors, each one
        // read by the light letter at 4.5:1), picked by a hash of the name. No colour is typed here.
        $fill = abs(crc32($label !== '' ? $label : 'default')) % 8 + 1;

        // the colour of the circle is a custom property that names the token, drawn by .letter-avatar
        return '<span class="letter-avatar ' . e(trim($extraClass)) . '" style="--bg:var(--av-' . $fill . ');' . panelImgVars($extraStyle, false) . '">' . e($initial) . '</span>';
    }
}

if (!function_exists('panelImgVars')) {
    /**
     * The size of a picture as the kit's custom properties (--w --h --r --fit), from the width / height / border-radius / object-fit
     * declarations a caller wrote; anything else is dropped (the kit's .pnl-img draws them). Returns ' style="--w:..;"' (with the leading
     * space) or '' - or, with $attribute false, just the declarations.
     */
    function panelImgVars(string $css, bool $attribute = true): string
    {
        $vars = [];
        foreach (['width' => 'w', 'height' => 'h', 'border-radius' => 'r', 'object-fit' => 'fit'] as $prop => $var) {
            if (preg_match('/(?<![\w-])' . $prop . '\s*:\s*([0-9.]+(?:px|%|em|rem)?|cover|contain|fill)\b/i', $css, $m)) {
                $vars[] = $var . ':' . $m[1];   // w:60px
            }
        }
        $decl = implode(';--', $vars);   // w:60px;--h:60px

        if ($decl === '') {
            return '';
        }

        return $attribute ? ' style="--' . $decl . '"' : '--' . $decl;
    }
}

if (!function_exists('adminImagePreview')) {
    /**
     * A grid thumbnail that enlarges on click. The URL is only ever an escaped
     * attribute value; the delegated [data-preview-src] handler in
     * app/Admin/bootstrap.php reads it back. Never put a stored value inside an
     * inline on* handler: HTML-entity escaping is decoded before the handler
     * runs, so it does not protect a JavaScript string.
     * $style is the size the caller wants (width / height / border-radius / object-fit); the kit draws it (.pnl-img, .pnl-img--zoom).
     */
    function adminImagePreview(string $url, string $style): string
    {
        $url = e($url);

        return '<img class="pnl-img pnl-img--zoom" src="' . $url . '" data-preview-src="' . $url . '"' . panelImgVars($style) . ' alt="" />';
    }
}

if (!function_exists('handleShowImageWithTypes')) {
    function handleShowImageWithTypes(string $uniqueId, ?string $url, int $width = null, int $height = null, $borderRadius = 50, $objectFit = 'cover'): string
    {
        $imageType = getFileExtension($url);
        // getImagePath() (the near-universal source of $url here) returns a
        // raw, unescaped string - every branch below builds HTML by hand, so the escaping belongs here, once,
        // after extension detection has used the raw value.
        $url = e($url);
        $w = (int) $width;
        $h = (int) $height;
        $r = (int) $borderRadius;
        $registered = \App\Admin\Support\GridImage::inline((string) $imageType, $uniqueId, $url, $w, $h, $r, $objectFit);
        if ($registered !== null) {
            return $registered;
        } elseif ($imageType == 'mp4') {
            return "
                <video width='$width' height='$height' controls autoplay muted loop>
                    <source src='$url' type='video/mp4'>
                    <source src='$url' type='video/webm'>

                    Your browser does not support the video tag.
                 </video>
                ";
        } elseif ($objectFit !== 'cover') {
            // $url is already escaped above - e() here would double-encode.
            return '<img class="pnl-img pnl-img--contain" src="' . $url . '" alt="">';
        }

        return "<img class='pnl-img pnl-img--round' src='$url' style='--w:{$w}px;--h:{$h}px;--r:{$r}%' alt='' />";
    }
}

if (!function_exists('animatedFilePreview')) {
    // Admin-form preview for a media file (image, video, animated webp, and the formats a feature
    // registered in GridImage). Renders the actual asset instead of dumping raw bytes.
    function animatedFilePreview(string $uniqueId, ?string $path, int $width = 120, int $height = 120): string
    {
        if (!$path) {
            return '';
        }

        $url = getImagePath($path);
        $ext = strtolower(getFileExtension($url));
        $fileName = e(basename(parse_url($url, PHP_URL_PATH) ?? $path));

        // The same component the grids use: video, webp/image and a registered animation play by themselves, looping.
        if (\App\Admin\Support\GridImage::knowsExtension($ext)) {
            return \App\Admin\Support\GridImage::product($url, $uniqueId, \App\Admin\Support\GridImage::KIND_AUTO, \App\Admin\Support\GridImage::SIZE_LG)
                . "<span class='help-block pnl-hint'>{$fileName}</span>";
        }

        $size = '';
        try {
            $bytes = \Illuminate\Support\Facades\Storage::size($path);
            $size = ' (' . round($bytes / 1024, 1) . ' KB)';
        } catch (\Throwable $e) {
            // remote/missing file: name only
        }

        return "<span class='help-block'>{$fileName}{$size}</span>";
    }
}
