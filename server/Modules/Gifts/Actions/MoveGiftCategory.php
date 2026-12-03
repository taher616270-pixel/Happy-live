<?php

namespace Modules\Gifts\Actions;

use Modules\Gifts\Entities\GiftCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Encore\Admin\Form;

class MoveGiftCategory extends RowAction
{
    public function name()
    {
        // الاسم ديناميكي بحسب الحالة الحالية
        return  __('move');
    }

    public function handle(Model $model, Request $request)
    {
        $gift = $this->row;
        $newCategory = $request->get('category_id');

        if (!$newCategory) {
            return $this->response()->error('Please select category')->refresh();
        }

        $gift->gift_category_id = $newCategory;
        $gift->enable = 0;
        $gift->save();

        \App\Support\TaggedCache::flush(['gifts']);

        $editUrl = admin_url('gifts/' . $gift->id . '/edit');

        return $this->response()->success(__("Gift moved successfully"))->redirect($editUrl);
    }

    // Popup form
    public function form()
    {
        $locale = app()->getLocale();

        // Category select
        $this->select('category_id', __('Select Category'))
            ->options(function () use ($locale) {
                // #442: this closure runs once per grid ROW (an action instance per row), and
                // each run read every category. The list is the same for the whole page, so it is
                // built once per REQUEST - on the request object, which does not outlive it
                // (a static would, under Octane, and a new category would stay invisible).
                $attributes = request()->attributes;
                $key = 'move_gift_category_options.' . $locale;

                if (! $attributes->has($key)) {
                    $categories = [];
                    foreach (GiftCategory::get() as $category) {
                        // title is an array cast: reset() on $category->title takes the __get
                        // return by reference and throws once neither key exists.
                        $titles = (array) $category->title;
                        $title = \Modules\Gifts\Entities\GiftCategory::adminTitle($titles);

                        $categories[$category->id] = $title;
                    }

                    $attributes->set($key, $categories);
                }

                return $attributes->get($key);
            })
            ->required();
    }
}
