<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Uploads\ActiveContent;
use App\Support\Uploads\UploadMimes;
use App\Support\Uploads\UploadScopes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Receives the raw-bytes PUT / DELETE for the local (white-label) equivalent of
 * the cloud pre-signed upload flow. Reached only via a temporary SIGNED route
 * (see App\Helpers\LocalUpload); the 'signed' middleware rejects any request
 * without a valid, unexpired signature, so this is a one-shot write capability
 * scoped to the exact object name that was signed.
 */
class LocalUploadController extends Controller
{
    /**
     * Media kinds this endpoint may write, keyed by the extension carried in
     * the signed object name. Everything under the public disk is served by
     * Octane straight from public/storage, so an uploaded .php/.phtml would be
     * executable - the extension allow-list is the first security boundary.
     *
     * The extension alone was the WHOLE boundary until now, and it is only a
     * claim: the name is minted by UploadObjectName::build() from the client
     * filename and Content-Type, both attacker-chosen. A caller could ask
     * /generate-upload-link for "x.png" and then PUT any bytes at all under
     * that name. assertContentMatches() is what turns the claim into a check.
     */
    private const KINDS = [
        'jpg'  => 'image',
        'jpeg' => 'image',
        'png'  => 'image',
        'gif'  => 'image',
        'webp' => 'image',
        'mp4'  => 'video',
        'mov'  => 'video',
        'webm' => 'video',
        'm4v'  => 'video',
        'mp3'  => 'audio',
        'wav'  => 'audio',
        'm4a'  => 'audio',
        'aac'  => 'audio',
        'ogg'  => 'audio',
        'pdf'  => 'document',
    ];

    /**
     * Per-kind ceiling on a single upload.
     *
     * One flat 256 MB cap applied to every kind, which meant a quarter-gigabyte
     * "song" was a legal upload and then streamed to every
     * listener connection. A cap is only meaningful next to what the kind
     * actually produces: a phone photo is single-digit MB, an audio track at
     * 320 kbps is ~2.4 MB per minute, and only video needs the old
     * headroom - so video keeps 256 MB and nothing else does.
     */
    private const MAX_BYTES_BY_KIND = [
        'image'    => 25 * 1024 * 1024,
        'audio'    => 20 * 1024 * 1024,
        'video'    => 256 * 1024 * 1024,
        'document' => 25 * 1024 * 1024,
    ];

    /**
     * Largest per-kind cap above, i.e. the biggest body this endpoint will
     * ever accept. Nothing here reads it: the enforced limit is always the
     * per-kind one. It is kept because Swoole package_max_length in
     * config/octane.php is sized against it by name, and that setting is the
     * ceiling that actually protects the worker - Swoole buffers the whole
     * body before any controller runs.
     */
    private const MAX_BYTES = 256 * 1024 * 1024;

    /**
     * Object names must stay inside the media tree - no traversal, no
     * executables. Returns the kind the extension claims.
     */
    private function assertSafeName(string $name): string
    {
        if ($name === ''
            || str_contains($name, '..')
            || str_starts_with($name, '/')
            || preg_match('#[^A-Za-z0-9_\-./]#', $name)
        ) {
            abort(422, __('Invalid object name'));
        }

        // A server mapping the php family by an inner extension (x.php.jpg) would run it, so no part of the name may carry one.
        if (preg_match('#\.(?:ph(?:p\d*|tml|ar|t|ps)|shtml?|inc)(?=\.|/|$)#i', $name)) {
            abort(422, __('Disallowed file type'));
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!array_key_exists($ext, self::KINDS)) {
            abort(422, __('Disallowed file type'));
        }

        return self::KINDS[$ext];
    }

    /**
     * Does the body actually contain the kind of media its name claims?
     *
     * Decided from the BYTES only. The request Content-Type header is not
     * consulted anywhere here - the client sets it, so it can assert anything -
     * and neither is the extension, beyond selecting which signature set has
     * to match.
     *
     * finfo/mime_content_type are deliberately not the authority. The libmagic
     * answer for the formats the app actually produces is version-dependent
     * (raw-ADTS .aac and untagged .mp3 commonly come back as
     * application/octet-stream, and an .m4a audio track reports video/mp4
     * because it is the same ISO-BMFF container), so an allow-list of libmagic
     * strings would have started rejecting genuine uploads on whichever client
     * had a different libmagic. The container signatures below are fixed by
     * the file formats themselves, so they behave the same on every install.
     */
    private function assertContentMatches(string $ext, string $body): void
    {
        if (!$this->matchesSignature($ext, $body)) {
            abort(422, __('File content does not match its type'));
        }

        $this->assertNotActiveContent($body, in_array(self::KINDS[$ext], ['image', 'video', 'audio'], true));
    }

    /** Container/codec magic for each accepted extension. */
    private function matchesSignature(string $ext, string $b): bool
    {
        $len = strlen($b);

        return match ($ext) {
            'jpg', 'jpeg' => str_starts_with($b, "\xFF\xD8\xFF"),
            'png'         => str_starts_with($b, "\x89PNG\r\n\x1A\n"),
            'gif'         => str_starts_with($b, 'GIF87a') || str_starts_with($b, 'GIF89a'),
            'webp'        => $len > 12 && str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP',
            'wav'         => $len > 12 && str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WAVE',
            'ogg'         => str_starts_with($b, 'OggS'),
            'webm'        => str_starts_with($b, "\x1A\x45\xDF\xA3"),

            // ISO base media (MP4/M4A/M4V) always carries the ftyp box type
            // first, at offset 4. Legacy QuickTime .mov may lead with a
            // different top-level atom instead.
            'mp4', 'm4v', 'm4a' => $this->isIsoBmff($b),
            'mov' => $this->isIsoBmff($b)
                || in_array(substr($b, 4, 4), ['moov', 'mdat', 'wide', 'free', 'skip', 'pnot'], true),

            // MPEG audio: an ID3v2 tag, or an MPEG frame sync. The sync is
            // searched for rather than required at offset 0, because an
            // ID3v1-only or zero-padded file starts with neither.
            'mp3' => str_starts_with($b, 'ID3') || $this->hasMpegSync($b, 0xE0),

            // Raw AAC is ADTS: same 11-bit sync word, layer bits zeroed.
            'aac' => str_starts_with($b, 'ID3') || $this->hasMpegSync($b, 0xF0),

            // The PDF spec tolerates leading bytes before the header.
            'pdf' => str_contains(substr($b, 0, 1024), '%PDF-'),

            default => false,
        };
    }

    /** The ftyp box at offset 4. */
    private function isIsoBmff(string $b): bool
    {
        return strlen($b) > 12 && substr($b, 4, 4) === 'ftyp';
    }

    /**
     * MPEG/ADTS frame sync (11 set bits) inside the first 64 KB, which is far
     * past any realistic ID3v2 tag including embedded cover art.
     */
    private function hasMpegSync(string $b, int $layerMask): bool
    {
        $window = substr($b, 0, 65536);
        $limit  = strlen($window) - 1;

        for ($i = 0; $i < $limit; $i++) {
            if ($window[$i] !== "\xFF") {
                continue;
            }
            $second = ord($window[$i + 1]);
            if (($second & 0xE0) === 0xE0 && ($second & $layerMask) === $layerMask) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refuse anything that could be interpreted rather than played, even when it is wrapped in a file that passed the signature
     * check above. The rule lives in ActiveContent so Uploads::store applies the very same one.
     */
    private function assertNotActiveContent(string $b, bool $confirmedMedia): void
    {
        if (ActiveContent::inBytes($b, $confirmedMedia)) {
            abort(422, __('File content does not match its type'));
        }
    }

    /** PUT: write the request body to storage/app/public/<name>. */
    public function put(Request $request, string $name)
    {
        $kind = $this->assertSafeName($name);
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $max  = self::MAX_BYTES_BY_KIND[$kind];

        // UP-1: a key under a declared UploadScope prefix is held to that scope (its cap and its mimes), on top of the kind
        // rules. Keys with no scope prefix (older uploads) keep the kind rules alone.
        $scope = UploadScopes::forObject($name);
        if ($scope !== null) {
            $mime = UploadMimes::forExtension($ext);
            if ($mime === null || ! $scope->allows($mime)) {
                abort(422, __('Disallowed file type'));
            }
            $max = min($max, $scope->maxBytes);
        }

        // Reject oversize uploads on the declared length before touching the
        // body. Read the header via the Request (not $_SERVER): under Swoole the
        // real client header is exposed through the Illuminate request, and the
        // hard ceiling that actually bounds worker memory is Swoole
        // package_max_length (config/octane.php) which rejects the body before
        // this controller ever runs.
        $declared = (int) $request->header('Content-Length', 0);
        if ($declared > $max) {
            abort(413, __('Upload too large'));
        }

        // Read through getContent(): Octane/Swoole populates the Illuminate
        // request body, NOT php://input (which is empty under Swoole - every
        // other raw-body reader in this app uses getContent() for the same
        // reason). The cap is enforced on the buffered length.
        $body = $request->getContent();
        $size = strlen($body);

        if ($size === 0) {
            abort(422, __('Empty upload'));
        }
        if ($size > $max) {
            abort(413, __('Upload too large'));
        }

        $this->assertContentMatches($ext, $body);

        Storage::disk(\App\Helpers\Common::webDisk())->put($name, $body);

        return response()->json(['name' => $name], 200);
    }

    /** DELETE: remove storage/app/public/<name> (idempotent). */
    public function delete(string $name)
    {
        $this->assertSafeName($name);

        Storage::disk(\App\Helpers\Common::webDisk())->delete($name);

        return response()->json(['name' => $name], 200);
    }
}
