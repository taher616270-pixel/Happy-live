<?php

namespace Modules\Emoji\Actions;

use Modules\Emoji\Entities\EmojiCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;

class MoveEmojiCategoryAction extends RowAction
{
    /**
     * Categories are read once per REQUEST (all the rows of a grid share them, which avoids N+1 queries), and kept on the request, not in
     * a static: under Octane a static outlives the request and the next one would see the categories (and the language) of this one.
     */
    private const REQUEST_KEY = 'emoji_move_picker.categories';

    public function name()
    {
        return  __('move');
    }

    public function handle(Model $model, Request $request)
    {
        $gift = $this->row;
        $newCategory = $request->get('category_id');

        if (!$newCategory) {
            return $this->response()->error(__('Please select category'))->refresh();
        }

        $gift->emoji_category_id = $newCategory;
        $gift->save();

        \App\Support\TaggedCache::flush(['emojis']);

        return $this->response()->success(__('emoji moved successfully'))->refresh();
    }

    // Popup form
    public function form()
    {
        $options = static::getCategoryOptions();

        $this->select('category_id', __('Select Category'))
            ->options($options)
            ->required();
    }

    /**
     * Get category options (cached per request to avoid N+1).
     */
    public static function getCategoryOptions(): array
    {
        $cached = request()->attributes->get(self::REQUEST_KEY);
        if ($cached !== null) {
            return $cached;
        }

        $locale = app()->getLocale();
        $categories = [];

        foreach (EmojiCategory::get() as $category) {
            // title is an array cast: reset() on $category->title takes the __get
            // return by reference and throws once neither key exists.
            $titles = (array) $category->title;
            $title = $titles[$locale] ?? $titles['en'] ?? (reset($titles) ?: '');

            $categories[$category->id] = $title;
        }

        request()->attributes->set(self::REQUEST_KEY, $categories);

        return $categories;
    }
}
