<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UtdStreamController extends Controller
{
    /**
     * Machine-readable refusal code the app branches on. The client reads THIS,
     * never the message — the message is translated and reworded, the code is
     * the contract.
     */
    public const REFUSAL_USER_BANNED = 'user_banned';

    public function token(Request $request)
    {
        StreamTokenRequest::validate($request);

        return app(StreamTokenMinter::class)->mint($request);
    }
}
