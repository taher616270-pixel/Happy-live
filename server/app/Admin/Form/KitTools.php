<?php

declare(strict_types=1);

namespace App\Admin\Form;

use Encore\Admin\Form;
use Encore\Admin\Form\Builder;
use Encore\Admin\Form\Tools;
use Illuminate\Support\Facades\Blade;

/**
 * The tools of a laravel-admin form drawn with the panel kit (form engine): there is no View button (the edit page shows the same record), Delete a ghost danger
 * button that asks through the kit confirm and deletes through the resource (public/js/panel-kit.js, [data-delete-url]); there is no List button,
 * the breadcrumb already leads back to the list. Installed on every form by AdminFormServiceProvider, keeping whatever the form's own callback set.
 */
class KitTools extends Tools
{
    public static function install(Form $form): void
    {
        $builder = $form->builder();
        $kit = new self($builder);
        $old = $builder->getTools();
        $kit->tools = $old->tools;
        $kit->appends = $old->appends;
        $kit->prepends = $old->prepends;

        (new \ReflectionProperty(Builder::class, 'tools'))->setValue($builder, $kit);
    }

    protected function renderList()
    {
        return '';
    }

    protected function renderView()
    {
        return Blade::render('<x-panel.button size="sm" icon="fa fa-eye" :href="$href">{{ $text }}</x-panel.button>', ['href' => $this->getViewPath(), 'text' => trans('admin.view')]);
    }

    /** The delete tool: the panel's confirm (not SweetAlert), then the same DELETE request laravel-admin sends and a return to the list (panel-kit.js, [data-ajax-delete]). */
    protected function renderDelete()
    {
        return Blade::render('<x-panel.button size="sm" variant="danger" icon="fa fa-trash" data-ajax-delete="{{ $url }}" data-list="{{ $list }}" data-confirm-message="{{ $message }}">{{ $text }}</x-panel.button>', ['url' => $this->getDeletePath(), 'list' => $this->getListPath(), 'message' => trans('admin.delete_confirm'), 'text' => trans('admin.delete')]);
    }

}
