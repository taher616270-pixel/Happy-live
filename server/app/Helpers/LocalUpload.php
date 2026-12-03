<?php

namespace App\Helpers;

use Illuminate\Support\Facades\URL;

/**
 * The "pre-signed upload URL" flow, served by this server.
 *
 * There is no bucket to pre-sign against: media lives on this server, so
 * instead of a cloud pre-signed URL the app is handed a temporary SIGNED
 * route on this server; it PUTs the bytes there and LocalUploadController
 * writes them to the 'public' disk under the SAME object name, so the media
 * is served at /storage/<name>.
 *
 * The URL is signed with an expiry (Laravel temporarySignedRoute), so it is a
 * one-shot, time-boxed write capability — not an open upload endpoint.
 */
class LocalUpload
{
    /** Minutes a generated upload/delete URL stays valid. */
    public const TTL_MINUTES = 15;


    /** Signed PUT URL the app uploads the raw bytes to. */
    public static function uploadUrl(string $name): string
    {
        return URL::temporarySignedRoute(
            'media.local.upload',
            now()->addMinutes(self::TTL_MINUTES),
            ['name' => $name]
        );
    }

    /** Signed DELETE URL matching the two-URL contract of the cloud path. */
    public static function deleteUrl(string $name): string
    {
        return URL::temporarySignedRoute(
            'media.local.delete',
            now()->addMinutes(self::TTL_MINUTES * 2),
            ['name' => $name]
        );
    }
}
