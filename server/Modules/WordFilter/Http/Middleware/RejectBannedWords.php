<?php

declare(strict_types=1);

namespace Modules\WordFilter\Http\Middleware;

use Modules\WordFilter\Support\BannedText;
use App\Errors\AppError;
use Modules\WordFilter\Support\TextFields;
use Closure;
use Illuminate\Http\Request;

/**
 * The word filter's gate: a request whose declared text field (Modules\WordFilter\Support\TextFields) holds a listed word of the
 * language that has a list is refused with 422 `word_filter.banned_word`, in the user's language, before anything is saved. A language with no
 * list can not be checked and passes (the port answers null). Whole words only; the matching is the port's.
 */
final class RejectBannedWords
{
    public function __construct(private readonly BannedText $banned)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $fields = TextFields::fieldsFor($request);
        if ($fields === []) {
            return $next($request);
        }

        // every language that has a list, not only the request's: BannedText checks them all
        $input = $request->all();
        foreach ($fields as $field) {
            foreach ($this->texts(data_get($input, $field)) as $text) {
                if ($this->banned->in($text)) {
                    throw AppError::of('word_filter.banned_word', [], null, [$field => [__('word_filter::errors.banned_word')]]);
                }
            }
        }

        return $next($request);
    }

    /** @return list<string> every string inside a value (a field, or the list a `*` path gave) */
    private function texts(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }
        if (! is_array($value)) {
            return [];
        }
        $out = [];
        array_walk_recursive($value, function ($v) use (&$out) {
            if (is_string($v)) {
                $out[] = $v;
            }
        });

        return $out;
    }
}
