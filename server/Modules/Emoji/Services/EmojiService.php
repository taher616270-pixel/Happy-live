<?php

namespace Modules\Emoji\Services;

use Modules\Emoji\Repositories\EmojiRepository;

class EmojiService
{
    public function __construct(
        private readonly EmojiRepository $emojiRepository,
    ) {}

     public function all($request)
    {
        return  $this->emojiRepository->index($request);
    }
}
