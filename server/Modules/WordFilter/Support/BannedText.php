<?php

declare(strict_types=1);

namespace Modules\WordFilter\Support;

use Modules\WordFilter\Contracts\BadWords;

/**
 * Does a text hold a listed word? Every language that has a list is checked, not only the request's: a changed language header must not get a
 * word through. A language with no list can not be checked and passes. Whole words only; the matching is the port's.
 */
final class BannedText
{
    public function __construct(private readonly BadWords $words)
    {
    }

    public function in(string $text): bool
    {
        $langs = array_values(array_unique(array_merge([app()->getLocale()], $this->words->languages())));
        foreach ($langs as $lang) {
            if ($this->words->matches($text, (string) $lang) === true) {
                return true;
            }
        }

        return false;
    }
}
