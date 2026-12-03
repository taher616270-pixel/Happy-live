<?php

namespace Modules\Levels\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Levels\Support\LevelPictures;

/**
 * Every level picture of every ladder, id => {img, aspect} (GET levels/catalog): the key of a user's `lv` attribute ("wealth,charm,charge") turns into a
 * picture here, so a screen that has the attribute draws the row with no request about the user. The pictures and their shapes are the ones GET levels/identity
 * answers (Modules\Levels\Support\LevelPictures reads both). Answers an ETag; a client that sends it back gets 304 and an empty body.
 */
class LevelCatalogController extends Controller
{
    public function catalog(Request $request)
    {
        $catalog = LevelPictures::catalog();
        $etag = '"levels-catalog-' . md5((string) json_encode($catalog)) . '"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, max-age=0, must-revalidate'];

        foreach (explode(',', (string) $request->header('If-None-Match')) as $sent) {
            $sent = trim($sent);
            if (str_starts_with($sent, 'W/')) {
                $sent = substr($sent, 2);
            }
            if ($sent === $etag) {
                return response('', 304, $headers);
            }
        }

        return Common::apiResponse(true, 'success', (object) $catalog)->withHeaders($headers);
    }
}
