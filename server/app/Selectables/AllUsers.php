<?php

namespace App\Selectables;

use App\Models\User;

use Encore\Admin\Grid\Filter;
use Encore\Admin\Grid\Selectable;

class AllUsers extends Selectable
{

    public $model = User::class;

    public function make()
    {
        $this->grid->model()
            ->select(['id', 'name', \App\Support\Identity\UserNumber::selectColumn()])
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'));


        $this->column('id');
        $this->column('uid');
        $this->column('name');
        // the picture comes from whichever feature keeps pictures; without one the avatar is the first letter of the name
        $this->column('avatar', __('Image'))->display(fn () => \Illuminate\Support\Facades\Blade::render(
            '<x-panel.avatar :src="$src" :name="$name" size="sm" />',
            ['src' => ($path = \App\Support\Avatar::of($this)) ? getImagePath($path) : null, 'name' => (string) $this->name]
        ));

        $this->filter(function (Filter $filter) {
            $filter->like('name');
        });
    }
}
