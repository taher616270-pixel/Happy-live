<?php

namespace Tests\Feature\Rbac\Fixtures;

use App\Models\Admin;
use Encore\Admin\Grid\Filter;
use Encore\Admin\Grid\Selectable;

/** A picker like the ones the screens hand to belongsTo(): ten rows a page, a name filter. */
final class ProbeSelectable extends Selectable
{
    public $model = Admin::class;

    public function make()
    {
        $this->grid->model()->where('email', 'like', 'pagerprobe_%')->orderBy('id');

        $this->column('id');
        $this->column('name');

        $this->filter(function (Filter $filter) {
            $filter->like('name');
        });
    }
}
