<?php

namespace App\Support\I18n;

/**
 * I18N-2: the one place a translatable text is normalised and hashed. The importer, the runtime and the sync all go through
 * here; two code paths with their own idea of "the same text" would store one text under two keys.
 */
final class TranslationText
{
    /** The language the keys are written in. It is never counted as missing. */
    public const SOURCE_LANGUAGE = 'en';

    /** English in any regional form (en, en-GB, en_US): the keys are already written in it, so it is never completed from another language */
    public static function isSourceLanguage(string $code): bool
    {
        return preg_match('/^en([-_]|$)/i', $code) === 1;
    }

    /**
     * The namespace the app's own keys live under. The translator never asks for it, so these rows can never change what the
     * server renders; they exist to be handed to the app as its bundle.
     */
    public const APP_NAMESPACE = '@app';

    /** CRLF/CR to LF, trimmed, Unicode NFC. For TEXTS (values, sources), never for keys. */
    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = trim($text);

        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return $text;
    }

    /**
     * sha1(namespace|group|key), the key EXACTLY as the code writes it. Not normalised on purpose: the translator looks a key
     * up by its exact bytes, so a key with a trailing space is a different key, and a hash that folded the two together would
     * make the stored one unreachable for one of them. Namespace and group are identifiers and cannot contain '|'.
     */
    public static function keyHash(?string $namespace, ?string $group, string $key): string
    {
        $namespace = ($namespace === null || $namespace === '' || $namespace === '*') ? '' : $namespace;

        return sha1($namespace . '|' . ($group ?? '') . '|' . $key);
    }

    public static function sourceHash(?string $sourceText): ?string
    {
        return $sourceText === null ? null : sha1(self::normalize($sourceText));
    }
}
