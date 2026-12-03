<?php

namespace App\Admin\Controllers;

use Encore\Admin\Grid;
use Encore\Admin\Show;
use Illuminate\Support\Str;
use App\Admin\Controllers\MainController;
use Encore\Admin\Layout\Content;
use App\Support\LocalizedText;

/** The permissions list is read-only: the roles pick from it, nothing is created, edited or deleted here. */
class PermissionController extends MainController
{
    public $permission_name = 'Permissions';

    /**
     * {@inheritdoc}
     */
    protected function title()
    {
        return trans('admin.permissions');
    }
    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('admin.permissions'))
            ->body($this->grid()));
    }

    // The list is closed to writing: the verbs below are the panel's own resource routes, and each one is refused.
    public function create(Content $content)
    {
        abort(403);
    }

    public function store()
    {
        abort(403);
    }

    public function edit($id, Content $content)
    {
        abort(403);
    }

    public function update($id)
    {
        abort(403);
    }

    public function destroy($id)
    {
        abort(403);
    }

    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('admin.permissions'))
            ->body($this->detail($id)));
    }


    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $permissionModel = config('admin.database.permissions_model');

        $grid = new Grid(new $permissionModel());
        \App\Admin\Support\GridSearch::over($grid, ['slug', 'name', 'http_path']);

        $grid->column('id', __('ID'))->sortable();
        $grid->column('slug', trans('admin.slug'));
        $grid->column('name', trans('admin.name'))->display(function ($value) {
            return \App\Support\PanelLabel::text(LocalizedText::of($this, 'name') ?? $value);
        });

        $grid->column('http_path', trans('admin.route'))->display(function ($path) {
            return collect(explode("\n", $path))->map(function ($path) {
                $method = $this->http_method ?: ['ANY'];

                if (Str::contains($path, ':')) {
                    list($method, $path) = explode(':', $path);
                    $method = explode(',', $method);
                }

                $method = collect($method)->map(function ($name) {
                    return strtoupper($name);
                })->map(function ($name) {
                    return \App\Admin\Grid\KitCell::badge($name, 'info');
                })->implode('&nbsp;');

                if (!empty(config('admin.route.prefix'))) {
                    $path = '/'.trim(config('admin.route.prefix'), '/').$path;
                }

                return "<div class='pnl-mb-xs'>$method<code>" . e($path) . "</code></div>";
            })->implode('');
        });

        $grid->column('created_at', trans('admin.created_at'));
        $grid->column('updated_at', trans('admin.updated_at'));

        $grid->disableCreateButton();
        $grid->disableBatchActions();
        $grid->actions(function (Grid\Displayers\Actions $actions) {
            $actions->disableEdit();
            $actions->disableDelete();
        });

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     *
     * @return Show
     */
    protected function detail($id)
    {
        $permissionModel = config('admin.database.permissions_model');

        $show = new Show($permissionModel::findOrFail($id));

        $show->field('id', __('ID'));
        $show->field('slug', trans('admin.slug'));
        $show->field('name', trans('admin.name'))->as(function ($value) {
            return \App\Support\PanelLabel::text(LocalizedText::of($this, 'name') ?? $value);
        });

        $show->field('http_path', trans('admin.route'))->unescape()->as(function ($path) {
            return collect(explode("\r\n", $path))->map(function ($path) {
                $method = $this->http_method ?: ['ANY'];

                if (Str::contains($path, ':')) {
                    list($method, $path) = explode(':', $path);
                    $method = explode(',', $method);
                }

                $method = collect($method)->map(function ($name) {
                    return strtoupper($name);
                })->map(function ($name) {
                    return \App\Admin\Grid\KitCell::badge($name, 'info');
                })->implode('&nbsp;');

                if (!empty(config('admin.route.prefix'))) {
                    $path = '/'.trim(config('admin.route.prefix'), '/').$path;
                }

                return "<div class='pnl-mb-xs'>$method<code>" . e($path) . "</code></div>";
            })->implode('');
        });

        $show->field('created_at', trans('admin.created_at'));
        $show->field('updated_at', trans('admin.updated_at'));

        return $show;
    }

}
