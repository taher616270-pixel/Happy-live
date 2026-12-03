<?php

namespace Modules\Gifts\Actions;

use Modules\Gifts\Entities\GiftCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Encore\Admin\Actions\BatchAction;
use Illuminate\Database\Eloquent\Collection;

class MoveGroupsGifts extends BatchAction
{
    public $name;

    public function __construct()
    {
        parent::__construct();
        $this->name = __('move');
    }

    public function handle(Collection $collection, Request $request)
    {
        $newCategory = $request->get('category_id');
        foreach ($collection as $model) {
            $model->update([
                'gift_category_id' => $newCategory,
            ]);
        }

        \App\Support\TaggedCache::flush(['gifts']);

        return $this->response()->success(__('Gift moved successfully'))->refresh();
    }



    public function form()
    {
        $locale = app()->getLocale();

        // Category select
        $this->select('category_id', __('Select Category'))
            ->options(function () use ($locale) {

                $categories = [];
                foreach (GiftCategory::whereNotIn('type', ['lucky_gift'])->get() as $category) {
                    // title is an array cast: reset() on $category->title takes the __get
                    // return by reference and throws once neither key exists.
                    $titles = (array) $category->title;
                    $title = \Modules\Gifts\Entities\GiftCategory::adminTitle($titles);

                    $categories[$category->id] = $title;
                }

                return $categories;
            })
            ->required();
    }
}
