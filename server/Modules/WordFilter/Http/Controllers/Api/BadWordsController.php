<?php

declare(strict_types=1);

namespace Modules\WordFilter\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\WordFilter\Support\BadWordsList;
use Illuminate\Http\Request;

/**
 * `GET /api/bad-words`: every active word of every language, once, as a plain list of strings (the owner's decision 2026-10-26:
 * the server refuses a banned word whatever language the request says, so the app checks the same set). Public: the sign-in
 * screen has text to check before anyone has a token. The ETag is the list's own state, so an unchanged list answers 304.
 * The app matches each word whole, with Unicode word boundaries, without case.
 */
class BadWordsController extends Controller
{
    public function index(Request $request, BadWordsList $list)
    {
        $etag = '"' . $list->version() . '"';
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304)->header('ETag', $etag);
        }

        return Common::apiResponse(true, '', $list->allWords())->header('ETag', $etag);
    }
}
