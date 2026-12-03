<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Builds the object name a signed upload URL points at.
 *
 * The name a phone sends is whatever its gallery or trimmer produced, and that
 * is not ASCII: an Arabic device names a trimmed clip
 * "306745_trimmed_24أغسطس2026-21_37_50.mp4" — the month spelled in Arabic.
 * That name went into the signed URL verbatim, and LocalUploadController's
 * assertSafeName() rejects anything outside [A-Za-z0-9_-./], so every video
 * upload from an Arabic phone was refused with 422 "Invalid object name"
 * the instant the upload began. The app retried, which is what the user saw as
 * a progress bar filling and restarting.
 *
 * Cloud installs never hit it: the signed URL points at object storage, which
 * accepts any name. It is only the white-label path, where the URL points back
 * at our own receiver, that validates — so this broke on client apps alone.
 *
 * Uniqueness comes from the unique-id prefix, so the original name is decoration:
 * transliterating it away loses nothing and keeps the URL inside the alphabet
 * the receiver accepts.
 */
class UploadObjectName
{
    /** Mirrors LocalUploadController::ALLOWED_EXTENSIONS. */
    private const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'mp4', 'mov', 'webm', 'm4v',
        'mp3', 'wav', 'm4a', 'aac', 'ogg',
        'pdf',
    ];

    public static function build(string $folder, string $clientName, string $mimeType = ''): string
    {
        return trim($folder, '/') . '/' . Str::uuid() . '_' . self::sanitise($clientName, $mimeType);
    }

    /**
     * An ASCII, extension-bearing filename the receiver will accept.
     */
    public static function sanitise(string $clientName, string $mimeType = ''): string
    {
        $clientName = str_replace('\\', '/', $clientName);
        $clientName = basename($clientName);            // never a path

        $extension = strtolower((string) pathinfo($clientName, PATHINFO_EXTENSION));
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $extension = self::extensionFromMime($mimeType) ?: 'bin';
        }

        $stem = (string) pathinfo($clientName, PATHINFO_FILENAME);
        // Transliterate first so "أغسطس" becomes letters rather than vanishing.
        $stem = Str::ascii($stem);
        $stem = preg_replace('/[^A-Za-z0-9_-]+/', '-', $stem) ?? '';
        $stem = trim($stem, '-_');
        $stem = substr($stem, 0, 60);

        if ($stem === '') {
            $stem = 'file';
        }

        return $stem . '.' . $extension;
    }

    /**
     * Is $name a structurally safe reference to an object we already stored?
     *
     * The app publishes a video by PUTting the bytes to the signed URL and then
     * posting back only the object NAME. That name lands in the stored url /
     * the stored source_url verbatim, so the shapes that must never get through are
     * the ones that stop being a name and start being a path or a URL.
     *
     * DENY-LIST BY DESIGN. It rejects dangerous shapes and permits everything
     * else - notably UNICODE and commas, which an allow-list would have eaten.
     *
     * Real object names are '<folder>/<name>' with EXACTLY ONE slash, so a rule that
     * banned slashes outright would reject real data. Names also carry Arabic
     * characters and commas, so any ASCII character class would break most
     * publishing. None contain '..', a leading '/', a backslash or '://'.
     *
     * DO NOT tighten this into a prefix or extension allow-list: 'pre-sign|videos|clips'
     * and 'mp4' are simply what one small install happened to produce.
     * An install using another folder, or mov/webm, would have publishing
     * refused - and it would read as a security rejection in the logs and look
     * like the guard working.
     */
    public static function isSafeReference(string $name): bool
    {
        if ($name === '' || strlen($name) > 255) {
            return false;
        }

        // NUL and any C0/C7F control character: log poisoning, and truncation
        // tricks against anything downstream that reads the value as a path.
        if (preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return false;
        }

        // Stops being a name: traversal, absolute path, Windows separator, or a
        // full URL pointing somewhere we do not own.
        if (str_contains($name, '..')
            || str_starts_with($name, '/')
            || str_contains($name, chr(92))
            || str_contains($name, '://')
        ) {
            return false;
        }

        // Exactly '<folder>/<name>', both halves non-empty - the shape every
        // stored row has and the shape build() produces.
        $parts = explode('/', $name);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return false;
        }

        return true;
    }

    private static function extensionFromMime(string $mimeType): ?string
    {
        return match (strtolower(trim(explode(';', $mimeType)[0]))) {
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            'video/webm' => 'webm',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'audio/mpeg' => 'mp3',
            'audio/wav', 'audio/x-wav' => 'wav',
            'audio/mp4', 'audio/x-m4a' => 'm4a',
            'audio/aac' => 'aac',
            'audio/ogg', 'application/ogg' => 'ogg',
            'application/pdf' => 'pdf',
            default => null,
        };
    }
}
