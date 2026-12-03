<?php

namespace Modules\Music\Services;

use Exception;
use App\Helpers\Common;
use Modules\Music\Repositories\MusicRepository;



class MusicService
{
    /**
     * Extensions a stored track reference may carry.
     *
     * The bytes never reach this app on the music path: the app PUTs them to
     * the signed URL from /generate-upload-link and posts back only the object
     * NAME, so there is no file here to sniff. This list is the audio subset of
     * LocalUploadController::ALLOWED_EXTENSIONS — the receiver that did see the
     * bytes accepts images, video and pdf too, and without this the room player
     * was handed whichever of them the caller named.
     */
    public const ALLOWED_AUDIO_EXTENSIONS = ['mp3', 'wav', 'm4a', 'aac', 'ogg'];

    public function __construct(private readonly MusicRepository $musicRepository,) {}


    public function all()
    {
        return $this->musicRepository->all();
    }

    public function userMusic($userId)
    {
        return $this->musicRepository->getByUser($userId);
    }

    public function destroyUserMusic($userId, $musicId)
    {
        return $this->musicRepository->deleteByUser($userId, $musicId);
    }
    public function create($userId, $url, $image, $name = null)
    {
        $data = [
            'user_id' => $userId,
            'url' => $url,
            'image' => $image,
            'name' => $name,
        ];

        if($image){
            $image_name = Common::upload('images', $image);
            $data['image'] = $image_name;
        }
        $this->musicRepository->create($data);
        return true;
    }
}
