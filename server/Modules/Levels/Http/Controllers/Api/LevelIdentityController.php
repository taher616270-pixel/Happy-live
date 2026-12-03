<?php

namespace Modules\Levels\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Levels\Support\LevelPictureAspect;
use Modules\Levels\Support\LevelPictures;

/**
 * The level pictures of the identity row (GET levels/identity?user_ids[]=…, 50 users at most): the wealth (sender), charm (receiver) and charge picture
 * of each user, for a whole screen of rows in three queries (the users, the tiers they sit on, and the add-on's charge pictures) — not one read per row.
 * A user with no picture for a ladder has `''` for it (the app draws nothing for it); every picture comes with its shape (`sender_aspect`, `receiver_aspect`, `charge_aspect`: width / height measured from the file, 228 / 73 when it cannot be read). The pictures are the stored paths, like every level payload.
 */
class LevelIdentityController extends Controller
{
    public const MAX = 50;

    public function images(Request $request)
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $request->query('user_ids'), 'is_scalar'))));
        $ids = array_slice(array_filter($ids, fn (int $id) => $id > 0), 0, self::MAX);
        if ($ids === []) {
            return Common::apiResponse(true, 'success', (object) []);
        }

        $users = User::query()->whereIn('id', $ids)->get(['id', 'sender_level', 'received_level']);
        $pictures = LevelPictures::forUsers($users);

        $out = [];
        foreach ($users as $user) {
            $p = $pictures[(int) $user->id];
            $out[(string) $user->id] = [
                'sender_img' => $p['sender'],
                'sender_aspect' => LevelPictureAspect::of($p['sender']),
                'receiver_img' => $p['receiver'],
                'receiver_aspect' => LevelPictureAspect::of($p['receiver']),
                'charge_img' => $p['charge'],
                'charge_aspect' => LevelPictureAspect::of($p['charge']),
            ];
        }

        return Common::apiResponse(true, 'success', (object) $out);
    }
}
