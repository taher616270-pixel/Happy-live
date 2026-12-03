<?php

namespace Modules\Emoji\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Illuminate\Support\Facades\Cache;
use Modules\Emoji\Entities\Emoji;

class EmojiRepository extends AbstractRepository
{


    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new Emoji());
    }

    public function index($request)
    {
        $resolver = function () use ($request) {
            $query = $this->model->query()->where('enable', 1);
            if ($request->emoji_category_id) {
                $query->where('emoji_category_id', $request->emoji_category_id);
            }
            return $query->select('id', 'pid', 'name', 'emoji', 'image_type','t_length', 'sort', 'name_en')->orderBy('sort')->get();
        };

        try {
            return \App\Support\TaggedCache::remember(['emojis'], 'emojis:all:cat:' . ($request->emoji_category_id ?: 'all'), now()->addSeconds(600 + rand(0, 120)), $resolver);
        } catch (\Exception $e) {
            // Non-tag-capable cache driver (e.g. file): degrade to an uncached query.
            return $resolver();
        }
    }
}
