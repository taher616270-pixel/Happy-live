<?php

namespace App\Admin\Controllers;

use App\Admin\Grid\KitCell;
use Encore\Admin\Auth\Database\OperationLog;
use Encore\Admin\Controllers\LogController;
use Encore\Admin\Grid;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;

/**
 * The operation log (auth/logs) on the kit: laravel-admin's own screen, bound to this class in AppServiceProvider so its route
 * and permission stay as they are. The method is a kit badge in the tone of what it does (reading neutral, writing success / info, deleting
 * danger) with its name, the path and the IP are kit code, the input is a kit code block (LTR, copyable); labels are translated.
 */
class OperationLogController extends LogController
{
    private const METHOD_TONES = ['GET' => 'neutral', 'POST' => 'success', 'PUT' => 'info', 'PATCH' => 'info', 'DELETE' => 'danger'];

    protected function grid()
    {
        $grid = new Grid(new OperationLog());
        $grid->model()->orderBy('id', 'DESC');

        $grid->column('id', __('ID'))->sortable();
        $grid->column('user.name', __('User'));
        $grid->column('user.email', __('Email'));
        $grid->column('method', __('Method'))->display(fn ($method) => KitCell::badge((string) $method, self::METHOD_TONES[$method] ?? 'neutral'));
        $grid->column('path', __('Path'))->display(fn ($path) => KitCell::code((string) $path));
        $grid->column('ip', __('IP'))->display(fn ($ip) => KitCell::code((string) $ip));
        $grid->column('input', __('Input'))->display(function ($input) {
            $input = Arr::except((array) json_decode((string) $input, true), ['_pjax', '_token', '_method', '_previous_']);
            if ($input === []) {
                return '<span class="pnl-dash">—</span>';
            }

            return Blade::render('<x-panel.code block wrap lang="JSON" :text="$json" />', ['json' => json_encode($input, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        });
        $grid->column('created_at', trans('admin.created_at'))->display(fn ($at) => '<bdi dir="ltr">' . e((string) $at) . '</bdi>');

        $grid->actions(function (Grid\Displayers\Actions $actions) {
            $actions->disableEdit();
            $actions->disableView();
        });
        $grid->disableCreateButton();
        // the one grid of the base that offers a download: the operation log (every other grid is closed, see GridExport)
        $grid->disableExport(false);

        $grid->filter(function (Grid\Filter $filter) {
            $userModel = config('admin.database.users_model');
            $filter->equal('user_id', __('User'))->select($userModel::all()->pluck('name', 'id'));
            $filter->equal('method', __('Method'))->select(array_combine(OperationLog::$methods, OperationLog::$methods));
            $filter->like('path', __('Path'));
            $filter->equal('ip', __('IP'));
        });

        return $grid;
    }
}
