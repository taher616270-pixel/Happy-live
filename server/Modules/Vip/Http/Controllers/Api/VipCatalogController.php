<?php

namespace Modules\Vip\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Vip\Support\VipIconPictures;

/**
 * Every VIP icon product with its picture and shape, product id => {img, anim, anim_type, aspect} (GET vip/catalog): the product id inside a user's `vip`
 * attribute ("level,productId") turns into a picture here, so a screen that has the attribute draws the badge with no request about the user. The shape is the
 * one GET vip/identity answers (Modules\Vip\Support\VipIconPictures shapes both). Answers an ETag; a client that sends it back gets 304 and an empty body.
 */
class VipCatalogController extends Controller
{
    public function __invoke(Request $request)
    {
        $catalog = VipIconPictures::catalog();
        $etag = '"vip-catalog-' . md5((string) json_encode($catalog)) . '"';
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
