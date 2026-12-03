<?php

declare(strict_types=1);

namespace Modules\WordFilter\Contracts;

/**
 * The word filter as the rest of the product asks for it (the owner's decision 2026-10-26: the filter is the base's, it refuses a banned word
 * before anything is saved, Modules\WordFilter\Http\Middleware\RejectBannedWords). matches() is null when there is no list for the language
 * (nothing to check against) and clean() then hands the text back as it is. A caller that must hold text back until a person reads it treats null as "cannot be checked".
 */
interface BadWords
{
    /** @return bool|null true when the text holds a listed word of $lang; null when there is no list for that language */
    public function matches(string $text, string $lang): ?bool;

    /** The text with every listed word of $lang replaced; the text itself when there is no list for that language. */
    public function clean(string $text, string $lang): string;

    /** @return list<string> the languages that have at least one active listed word (the gate checks them all, so a changed language header does not get a word through) */
    public function languages(): array;

    /** One regex (with delimiters and flags) matching any listed word of $lang, or null when there is no list for that language. */
    public function regex(string $lang): ?string;
}
