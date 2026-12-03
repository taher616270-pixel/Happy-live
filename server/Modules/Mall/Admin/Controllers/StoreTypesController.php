<?php

namespace Modules\Mall\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Modules\Mall\Services\StoreTypes;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;

/**
 * «أنواع المتجر» (voice-room/meow-live-backend#715): the order of the store's tabs and which kinds are open. The app reads
 * it from `app-check` (`mall_types`); the mall endpoints refuse a stopped kind. Same gate as the products screen (`store`):
 * who may see the products sees this, who may edit them saves it.
 */
class StoreTypesController extends MainController
{
    public $permission_name = 'store';

    public function index(Content $content)
    {
        $rows = array_map(fn ($r) => $r + ['name' => StoreTypes::label($r['type'])], StoreTypes::all());

        return parent::index($content
            ->title(__('Store Types'))
            ->body(view('mall::store_types', ['rows' => $rows, 'canEdit' => Admin::user()->can('*') || Admin::user()->can('edit-store')])));
    }

    public function save()
    {
        $this->authorizeEdit();

        StoreTypes::save(
            array_values((array) request('order', [])),
            array_values((array) request('enabled', []))
        );

        admin_success(__('Success'), __('Settings updated successfully!'));

        return redirect(admin_url('store-types'));
    }

    private function authorizeEdit(): void
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }
    }
}
